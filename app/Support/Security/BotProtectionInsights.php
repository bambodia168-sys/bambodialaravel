<?php

namespace App\Support\Security;

use App\Models\AuditEvent;
use App\Models\TurnstileBotProtection;
use Illuminate\Support\Facades\Route;

final class BotProtectionInsights
{
    private const ROUTES = [
        ['Password sign-in','login.store','protect_login'],
        ['Account registration','register.store','protect_registration'],
        ['Password reset request','password.email','protect_password_reset'],
        ['Password reset completion','password.update',null],
        ['Two-factor challenge','login.two-factor.verify',null],
        ['Passkey sign-in options','login.passkeys.options',null],
        ['Passkey sign-in','login.passkeys.authenticate',null],
        ['External sign-in start','social.start',null],
        ['External sign-in callback','social.callback',null],
        ['Google registration','social.google.registration.store',null],
        ['LinkedIn confirmation code','social.linkedin.code',null],
        ['LinkedIn registration','social.linkedin.store',null],
        ['Account email verification request','verification.send',null],
    ];

    private const MARKETPLACE_ROUTES = [
        ['Public marketplace search','marketplace.search'],
        ['Blog comments','blog.comments.store'],
        ['Marketplace discussion','detail.comments.store'],
        ['Support ticket creation','account.support.store'],
        ['Order reviews','account.orders.review.store'],
        ['Service inquiries','inquiries.store'],
        ['Job applications','jobs.apply'],
        ['Creator applications','creator.apply.store'],
        ['Checkout order submission','checkout.place'],
        ['Product downloads','account.downloads.file'],
        ['Support attachments','support.attachments.download'],
        ['Service delivery downloads','inquiries.delivery.download'],
    ];

    public static function marketplaceLimits(): array
    {
        $rows=[];
        foreach (self::MARKETPLACE_ROUTES as [$label,$name]) {
            $route=Route::getRoutes()->getByName($name);
            $limits=[];
            foreach ($route?->gatherMiddleware()??[] as $middleware) {
                if (!is_string($middleware)||!str_starts_with($middleware,'throttle:')) continue;
                $parts=explode(',',substr($middleware,9));
                $limits[]=count($parts)>=2&&ctype_digit($parts[0])&&ctype_digit($parts[1])
                    ?$parts[0].' requests / '.$parts[1].' min':'Named limiter';
            }
            $rows[]=['label'=>$label,'route'=>$route?->uri(),'methods'=>$route?->methods()??[],'limits'=>$limits];
        }
        return $rows;
    }

    private const AUDIT = [
        'security.bot.policy.updated'=>'Monitoring policy changed',
        'security.turnstile.configured'=>'Keys configured',
        'security.turnstile.tested'=>'Successful connection test',
        'security.turnstile.status.changed'=>'Protection settings changed',
        'security.turnstile.removed'=>'Configuration removed',
    ];

    public static function coverage(?TurnstileBotProtection $config): array
    {
        $rows=[];
        foreach (self::ROUTES as [$label,$name,$field]) {
            $route=Route::getRoutes()->getByName($name);
            $limits=[];
            foreach ($route?->gatherMiddleware()??[] as $middleware) {
                if (!is_string($middleware) || ! str_starts_with($middleware,'throttle:')) continue;
                $parts=explode(',',substr($middleware,9));
                if (count($parts)>=2 && ctype_digit($parts[0]) && ctype_digit($parts[1])) {
                    $limits[]=$parts[0].' requests / '.$parts[1].' min';
                } else {
                    $limits[]='Named limiter';
                }
            }
            $rows[]=[
                'label'=>$label,'route'=>$route?->uri(),'methods'=>$route?->methods()??[],
                'supported'=>$field!==null,
                'protected'=>$route && $field && $config?->is_enabled && $config->{$field},
                'limits'=>$limits,
            ];
        }
        return $rows;
    }

    public static function audit(): array
    {
        return AuditEvent::query()->whereIn('event',array_keys(self::AUDIT))
            ->latest('created_at')->latest('id')->limit(30)->get(['event','created_at'])
            ->map(fn($event)=>['label'=>self::AUDIT[$event->event], 'at'=>$event->created_at])->all();
    }
}
