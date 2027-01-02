<?php

namespace App\Support\Security;

use App\Models\AuditEvent;
use App\Models\CloudflareWafConnection;
use App\Models\SecurityAlertRule;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class CloudflareWafMonitor
{
    public const ALERTS = [
        'security.waf.connection.failed'=>'Cloudflare WAF provider connection lost',
        'security.waf.visibility_lost'=>'Cloudflare WAF inventory visibility lost',
        'security.waf.rules.changed'=>'Cloudflare WAF configuration changed',
        'security.waf.block_sample'=>'Cloudflare WAF high observed block sample',
        'security.waf.disconnected'=>'Cloudflare WAF monitoring disconnected',
    ];
    public const SECTIONS=['overview','inventory','analytics','audit','alerts','connection'];
    public const EXPECTED=[
        'http_request_firewall_custom'=>[
            'Bambodia - Deny private application files'=>'block',
            'Bambodia - Rate limit apex host only'=>'skip',
        ],
        'http_ratelimit'=>['Bambodia - Authentication burst protection'=>'block'],
    ];
    public const STATES=[
        'available'=>'Read verified',
        'pending'=>'Awaiting first full sync',
        'access_denied'=>'Permission denied or invalid token',
        'not_returned'=>'Entry not returned; coverage unverified',
        'rate_limited'=>'Provider request limit reached',
        'provider_error'=>'Provider error',
        'unreachable'=>'Provider unreachable',
        'invalid_response'=>'Unexpected provider response',
        'analytics_unavailable'=>'Analytics unavailable for token or plan',
        'invalid_credentials'=>'Invalid credential format',
        'zone_mismatch'=>'Zone hostname does not match this website',
        'credential_unreadable'=>'Stored credential could not be decrypted',
        'partial'=>'Partial provider visibility',
    ];

    public function __construct(private CloudflareWafInspector $inspector) {}

    public function connect(string $zoneId, string $token, User $actor, Request $request): string
    {
        return Cache::lock('cloudflare-waf-monitor',90)->get(function () use ($zoneId,$token,$actor,$request): string {
            $zone=$this->inspector->validZone($zoneId,$token);
            if ($zone['state']!=='available') return $zone['state'];
            DB::transaction(function () use ($zoneId,$token,$zone,$actor,$request): void {
                CloudflareWafConnection::query()->updateOrCreate(['id'=>1],[
                    'zone_id'=>$zoneId,'api_token'=>$token,'snapshot'=>['zone'=>$zone],
                    'rule_fingerprints'=>null,'last_status'=>'pending','checked_at'=>null,'attempted_at'=>null,
                ]);
                AuditEvent::record('security.waf.connected',$actor,$request);
            },3);
            return 'connected';
        }) ?: 'busy';
    }

    public function refresh(?User $actor=null, ?Request $request=null): string
    {
        return Cache::lock('cloudflare-waf-monitor',90)->get(function () use ($actor,$request): string {
            $connection=CloudflareWafConnection::query()->find(1);
            if (! $connection) return 'disconnected';
            if ($connection->attempted_at && $connection->attempted_at->gt(now()->subMinute())) return 'recent';
            // One provider call sequence at a time, with credentials only
            // decrypted inside the operation.
            try {
                $result=$this->inspector->inspect($connection->zone_id,$connection->api_token);
            } catch (DecryptException) {
                $result=['state'=>'credential_unreadable'];
            }
            $eventRequest=$request??Request::create('/artisan/security/waf-sync','POST');
            return DB::transaction(function () use ($connection,$result,$actor,$eventRequest): string {
                $current=CloudflareWafConnection::query()->lockForUpdate()->find(1);
                if (! $current || $current->getRawOriginal('api_token')!==$connection->getRawOriginal('api_token')) return 'changed';
                $previous=$current->last_status;
                $current->attempted_at=now();
                if ($result['state']!=='available') {
                    $current->last_status=$result['state']; $current->save();
                    if (in_array($previous,['available','partial','pending'],true)) {
                        AuditEvent::record('security.waf.connection.failed',$actor,$eventRequest);
                    }
                    return $current->last_status;
                }
                $snapshot=$result['snapshot'];
                $old=$current->rule_fingerprints??[];
                $changed=false;
                foreach ($result['fingerprints'] as $phase=>$hash) {
                    if (isset($old[$phase]) && $old[$phase]!==$hash) $changed=true;
                    $old[$phase]=$hash;
                }
                $inventoryAvailable=isset($result['fingerprints']['http_request_firewall_custom'],$result['fingerprints']['http_ratelimit']);
                $allVisible=$inventoryAvailable&&$snapshot['events']['state']==='available'
                    && collect($snapshot['settings'])->every(fn($s)=>$s['state']==='available');
                if ($changed) AuditEvent::record('security.waf.rules.changed',$actor,$eventRequest);
                $oldPhases=$current->snapshot['phases']??[];
                $previousInventory=($oldPhases['http_request_firewall_custom']['state']??null)==='available'
                    &&($oldPhases['http_ratelimit']['state']??null)==='available';
                if (!$inventoryAvailable && $previousInventory) AuditEvent::record('security.waf.visibility_lost',$actor,$eventRequest);
                // One alertable observation per hour, never translate sampled
                // event rows into unsampled request counts or attack claims.
                if ($snapshot['events']['state']==='available' && ($snapshot['events']['actions']['block']??0)>=50
                    && ! AuditEvent::query()->where('event','security.waf.block_sample')->where('created_at','>=',now()->subHour())->exists()) {
                    AuditEvent::record('security.waf.block_sample',$actor,$eventRequest);
                }
                $current->fill(['snapshot'=>$snapshot,'rule_fingerprints'=>$old,'checked_at'=>now(),
                    'last_status'=>$allVisible?'available':'partial'])->save();
                if ($actor) AuditEvent::record('security.waf.synced',$actor,$eventRequest);
                return $current->last_status;
            },3);
        }) ?: 'busy';
    }

    public function disconnect(User $actor, Request $request): bool
    {
        return (bool) Cache::lock('cloudflare-waf-monitor',90)->get(function () use ($actor,$request): bool {
            return DB::transaction(function () use ($actor,$request): bool {
                $connection=CloudflareWafConnection::query()->lockForUpdate()->find(1);
                if (!$connection) return true;
                $connection->delete();
                AuditEvent::record('security.waf.disconnected',$actor,$request);
                return true;
            },3);
        });
    }

    public function dashboard(): array
    {
        // Select only metadata, not encrypted credential material.
        $connection=CloudflareWafConnection::query()->select(['id','zone_id','snapshot','checked_at','attempted_at','last_status'])->find(1);
        $snapshot=$connection?->snapshot??[];
        $fresh=$connection && in_array($connection->last_status,['available','partial'],true)
            && $connection->checked_at && $connection->checked_at->gte(now()->subMinutes(30)) && $connection->checked_at->lte(now());
        $host=parse_url((string)config('app.url'),PHP_URL_HOST);
        $history=AuditEvent::query()->whereIn('event',array_merge(array_keys(self::ALERTS),['security.waf.connected','security.waf.synced']))
            ->with('actor:id,name')->latest('created_at')->limit(30)->get();
        $alertRules=SecurityAlertRule::query()->whereIn('event',array_keys(self::ALERTS))->orderBy('name')->get();
        return ['connection'=>$connection,'snapshot'=>$snapshot,'fresh'=>$fresh,'audit'=>$this->audit($snapshot,$fresh,$host),
            'history'=>$history,'alertRules'=>$alertRules,'host'=>$host];
    }

    private function audit(array $snapshot, bool $fresh, ?string $host): array
    {
        $rows=[];
        $add=function (string $title, string $state, string $message) use (&$rows,$fresh): void {
            $rows[]=['title'=>$title,'state'=>$fresh?$state:'Unverified','message'=>$fresh?$message:'A fresh provider read is required.'];
        };
        $zone=$snapshot['zone']??[];
        $zoneActive=($zone['status']??null)==='active'&&($zone['paused']??null)===false;
        $add('Cloudflare zone active',$zoneActive?'Pass':'Review',$zoneActive?'Provider confirms the zone is active and not paused.':'Review the zone status in Cloudflare.');
        foreach (self::EXPECTED as $phase=>$expected) {
            if ($host!=='bambodia.com') continue;
            $data=$snapshot['phases'][$phase]??[];
            foreach ($expected as $name=>$action) {
                $matching=collect($data['rules']??[])->where('name',$name)->where('enabled',true)->where('action',$action);
                $visible=($data['state']??null)==='available';
                $matched=$matching->count()===1;
                // A matching label/action is not proof that the provider expression
                // is scoped safely. Keep scope review separate from inventory presence.
                $state=!$visible?'Unverified':'Review';
                $message=!$visible?'Rule inventory not returned.':($matched
                    ?'Rule name, enabled state and action match. Expression scope and evaluation-order impact still require review in Cloudflare.'
                    :'Expected active rule was not uniquely found.');
                if ($phase==='http_ratelimit'&&$visible&&$matched) {
                    $rule=$matching->first();
                    if ([$rule['threshold'],$rule['period'],$rule['mitigation']]!==[30,10,10]) {
                        $message='Rule name/action match, but rate parameters differ from the audited baseline; expression scope also requires review.';
                    } else {
                        $message='Rule name/action and 30 / 10s / 10s parameters match. Host scope and expression still require review in Cloudflare.';
                    }
                }
                $add($name,$state,$message);
            }
        }
        $managed=$snapshot['phases']['http_request_firewall_managed']??[];
        $managedVisible=($managed['state']??null)==='available';
        $managedCount=count($managed['rules']??[]);
        $add('Managed WAF phase entrypoint',
            !$managedVisible?'Unverified':'Review',
            !$managedVisible?'Cloudflare did not return this phase entrypoint. This does not prove managed protection is disabled; verify plan entitlement and provider permissions.'
                :($managedCount>0?'Managed ruleset inventory returned, but per-rule coverage and entitlement still require review.':'Entrypoint returned without managed rules; verify coverage directly in Cloudflare.'));

        foreach (['browser_check','page_shield','always_use_https','ssl'] as $key) {
            $setting=$snapshot['settings'][$key]??[];
            $known=($setting['state']??null)==='available';
            $okay=$key==='ssl'?($setting['value']??null)==='strict':($setting['value']??null)==='on';
            $add(CloudflareWafInspector::SETTINGS[$key],!$known?'Unverified':($okay?'Pass':'Review'),
                !$known?'Setting not returned.':($okay?'Recommended value confirmed.':'Review provider setting; no automatic changes.'));
        }
        return $rows;
    }
}
