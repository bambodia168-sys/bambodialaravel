<?php

namespace App\Support;

use App\Models\AuditEvent;
use App\Models\AccountNotification;
use App\Models\ProductFileVersion;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class VaultReleaseScreening
{
    public const QUEUED = 'Queued for background ClamAV screening.';

    public static function run(ProductFileVersion $version, User $actor, Request $request, VaultMalwareScanner $scanner): string
    {
        abort_unless(in_array($version->status,['pending','approved'],true),409);
        $path=ProductVault::verifiedPath($version->storage_path,$version->sha256,(int)$version->byte_size);
        abort_unless($path!==null,409,'Private file is missing or fails integrity validation.');

        // Scan the immutable private original, never a URL or user-supplied filesystem path.
        $result=$scanner->scanFile($path);
        abort_unless(in_array($result['status']??null,['clean','infected','error'],true),500);

        DB::transaction(function()use($request,$version,$result,$actor): void {
            $locked=ProductFileVersion::query()->lockForUpdate()->findOrFail($version->id);
            abort_unless(in_array($locked->status,['pending','approved'],true),409);
            abort_unless(ProductVault::verifiedPath($locked->storage_path,$locked->sha256,
                (int)$locked->byte_size)!==null,409,'File integrity changed during screening.');

            $status=$result['status'];
            $attributes=[
                'malware_scan_status'=>$status,
                'malware_scanned_sha256'=>$status==='clean'?$locked->sha256:null,
                'malware_scan_engine'=>($status==='error'?null:mb_substr((string)($result['engine']??''),0,180))?:null,
                'malware_scanned_at'=>now(),
                'malware_scanned_by'=>$actor->id,
                'malware_scan_note'=>mb_substr((string)($result['note']??'Scanner returned no details.'),0,2000),
            ];
            if($status==='infected'){
                $attributes['status']=$locked->status==='approved'?'disabled':'rejected';
                $attributes['reviewed_at']=now();
                $attributes['reviewed_by']=$actor->id;
                $attributes['review_note']='Distribution blocked following antivirus threat detection.';
            }
            $locked->update($attributes);
            if ($status === 'infected') {
                AccountNotification::deliver(
                    (int) $locked->product()->firstOrFail()->user_id,
                    'vault.version.reviewed',
                    'Product file release blocked',
                    'Your uploaded release was blocked after malware screening.',
                    '/studio/products/'.$locked->marketplace_listing_id.'/releases'
                );
            }
            AuditEvent::record('vault.malware.'.$status,$actor,$request);
        });

        return $result['status'];
    }

    public static function processNext(): bool
    {
        $version=ProductFileVersion::query()->whereIn('status',['pending','approved'])
            ->where('malware_scan_status','pending')->where('malware_scan_note',self::QUEUED)
            ->oldest('id')->first();
        if(!$version) return false;
        $actor=User::query()->find($version->malware_scanned_by);
        if(!$actor || !in_array($actor->role,['admin','super_admin'],true) || $actor->account_status!=='active'){
            $version->update(['malware_scan_status'=>'error','malware_scan_note'=>'Authorized reviewer is no longer available.']);
            return true;
        }
        try {
            self::run($version,$actor,Request::create('/artisan/vault:scan-queued','POST'),app(VaultMalwareScanner::class));
        } catch (\Throwable $error) {
            report($error);
            ProductFileVersion::query()->whereKey($version->id)->where('malware_scan_note',self::QUEUED)
                ->update(['malware_scan_status'=>'error','malware_scan_note'=>'Background screening failed. Requeue after checking scanner health.']);
        }
        return true;
    }
}
