<?php

namespace App\Support;

use App\Models\{EmailDelivery, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

final class AdministrativeAccountEmails
{
    public const STATUS_EVENTS = ['account.suspended','account.restored'];
    private const STATUS_ACTIONS = ['security.suspended','security.restored','security.archived'];
    private const ACTIONS = [
        'security.password_changed'=>'account.password.changed',
        'security.suspended'=>'account.suspended',
        'security.restored'=>'account.restored',
    ];
    private const PREFIX = 'admin-v1:';

    public static function hasAdministrativeBinding(EmailDelivery $delivery): bool
    {
        $snapshot=$delivery->context['snapshot'] ?? null;
        return is_string($snapshot) && str_starts_with($snapshot,self::PREFIX);
    }

    private static function path(string $event): string
    {
        return route(match($event) {
            'account.suspended'=>'support',
            'account.restored'=>'account',
            default=>'account.security',
        }, absolute:false);
    }

    private static function eligible(User $recipient,string $event): bool
    {
        return $recipient->hasVerifiedEmail()
            && $recipient->account_status===($event==='account.suspended'?'suspended':'active');
    }

    private static function snapshot(User $recipient,object $source,string $event): string
    {
        // Authenticate administrative source and verified mailbox without storing
        // actor identity, raw email, credential material or internal reason in mail context.
        return self::PREFIX.hash_hmac('sha256',json_encode([
            $event,(int)$source->id,(int)$source->actor_id,(int)$recipient->id,
            $recipient->email,$recipient->email_verified_at?->format('Y-m-d H:i:s.u'),
        ], JSON_THROW_ON_ERROR),config('app.key'));
    }

    private static function source(int $id, User $recipient, string $event): ?object
    {
        $row=DB::table('user_management_events')->where('id',$id)->where('user_id',$recipient->id)->first();
        if (!$row || (int)$row->actor_id<=0 || (self::ACTIONS[$row->action]??null)!==$event
            || !self::eligible($recipient,$event) || !$row->created_at
            || $recipient->email_verified_at->gt(Carbon::parse($row->created_at))) return null;
        $fields=json_decode((string)$row->changed_fields,true);
        if ($fields!==[$event==='account.password.changed'?'password':'account_status']) return null;
        if (in_array($event,self::STATUS_EVENTS,true)) {
            $latest=DB::table('user_management_events')->where('user_id',$recipient->id)
                ->whereIn('action',self::STATUS_ACTIONS)->max('id');
            if ((int)$latest!==$id) return null;
        }
        return $row;
    }

    // Inside existing locked User Manager transactions, after the mutation and
    // its dedicated persisted management event.
    public static function queue(int $sourceId, User $recipient): bool
    {
        $row=DB::table('user_management_events')->where('id',$sourceId)->where('user_id',$recipient->id)->first();
        $event=$row ? (self::ACTIONS[$row->action]??null) : null;
        if (!$event || !(EmailOutbox::template($event)['enabled']??false)) return false;
        $current=User::query()->find($recipient->id);
        if (!$current || !self::eligible($recipient,$event) || !self::eligible($current,$event)
            || !hash_equals(self::snapshot($recipient,$row,$event),self::snapshot($current,$row,$event))) return false;
        if (!self::source($sourceId,$current,$event)) return false;
        $delivery=EmailOutbox::queue($event,(int)$current->id,'admin-event-'.$sourceId,
            ['source_id'=>$sourceId,'snapshot'=>self::snapshot($current,$row,$event)],self::path($event));
        return $delivery!==null && self::stillApplies($delivery,$current);
    }

    public static function invalidateOlderStatus(User $user): void
    {
        // A worker still validates the latest source and state. Already claimed
        // or transmitted mail cannot be reliably recalled.
        EmailDelivery::query()->where('user_id',$user->id)->whereIn('event',self::STATUS_EVENTS)
            ->whereIn('status',['queued','failed'])->update(['status'=>'skipped']);
    }

    public static function stillApplies(EmailDelivery $delivery,User $recipient): bool
    {
        $event=$delivery->event;
        $id=$delivery->context['source_id']??null;
        if (!in_array($event,self::ACTIONS,true) || !is_int($id) || $id<=0
            || !self::hasAdministrativeBinding($delivery) || $delivery->email_campaign_id!==null
            || (int)$delivery->user_id!==(int)$recipient->id || !self::eligible($recipient,$event)
            || ($delivery->context['target_path']??null)!==self::path($event)) return false;
        $row=self::source($id,$recipient,$event);
        return $row!==null && hash_equals(self::snapshot($recipient,$row,$event),$delivery->context['snapshot']);
    }
}
