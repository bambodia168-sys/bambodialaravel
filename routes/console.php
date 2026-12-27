<?php

use App\Models\AccountNotification;
use App\Models\AuditEvent;
use App\Models\MarketplaceOrder;
use App\Models\User;
use App\Support\AutomationRunMonitor;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('audit:prune {--days=90}', function (): int {
    $days = (int) $this->option('days');
    if ($days < 30 || $days > 365) {
        $this->error('Retention must be between 30 and 365 days.');

        return 1;
    }

    $deleted = AuditEvent::query()->where('created_at', '<', now()->subDays($days))->delete();
    $this->info($deleted.' expired audit entries deleted.');

    return 0;
})->purpose('Delete audit records older than the configured retention period');

AutomationRunMonitor::watch('audit-prune', Schedule::command('audit:prune --days=90')->dailyAt('03:15')->withoutOverlapping());


// Local shell/aaPanel recovery for a broken third-party bot verification provider.
// Not exposed through web routes and deliberately never prints private keys.
Artisan::command('security:turnstile-disable', function (): int {
    $settings = \App\Models\TurnstileBotProtection::current();
    if (! $settings || ! $settings->is_enabled) {
        $this->info('Turnstile is already disabled.');
        return 0;
    }
    $settings->update(['is_enabled' => false]);
    \App\Models\AuditEvent::record(
        'security.turnstile.status.changed',
        null,
        \Illuminate\Http\Request::create('/artisan/security/turnstile-disable','POST')
    );
    $this->info('Turnstile disabled. Existing login rate limits remain active.');
    return 0;
})->purpose('Emergency recovery: disable Cloudflare Turnstile via authenticated server shell');


// Real event thresholds and in-app notification delivery. No external traffic,
// no raw IP logs, and no malware/intrusion-detection claims.
Artisan::command('security:alerts-scan', function (): int {
    $count = app(\App\Support\Security\SecurityAlertMonitor::class)->scan();
    $this->info($count.' security alerts created from recorded audit events.');
    return 0;
})->purpose('Evaluate configured security audit alert rules and notify super-admins');

AutomationRunMonitor::watch('security-alerts', Schedule::command('security:alerts-scan')->everyMinute()->withoutOverlapping());

Artisan::command('security:bot-scan', function (): int {
    $this->info(app(\App\Support\Security\BotProtectionMonitoring::class)->scan().' aggregate bot signals recorded.');
    return 0;
})->purpose('Evaluate observed bot challenge thresholds; never block users');
AutomationRunMonitor::watch('bot-scan', Schedule::command('security:bot-scan')->everyMinute()->withoutOverlapping());

Artisan::command('security:bot-prune', function (): int {
    $this->info(app(\App\Support\Security\BotProtectionMonitoring::class)->prune().' expired aggregate bot records removed.');
    return 0;
})->purpose('Retain 90 UTC calendar days of bot monitoring aggregates');
AutomationRunMonitor::watch('bot-prune', Schedule::command('security:bot-prune')->dailyAt('03:25')->withoutOverlapping());

Artisan::command('security:waf-sync', function (): int {
    $state=app(\App\Support\Security\CloudflareWafMonitor::class)->refresh();
    $this->info('Cloudflare WAF monitoring: '.$state);
    return 0;
})->purpose('Read and sanitize Cloudflare WAF inventory and event sample; never change edge settings');
AutomationRunMonitor::watch('waf-sync', Schedule::command('security:waf-sync')->everyFifteenMinutes()->withoutOverlapping(5)->runInBackground());

Artisan::command('features:apply-due', function (): int {
    $counts=app(\App\Support\Security\FeatureChangeControl::class)->runDue();
    $this->info('Feature changes: '.$counts['applied'].' applied, '.$counts['skipped'].' skipped.');
    return 0;
})->purpose('Apply explicitly approved due feature changes; skip stale or unauthorized requests');
AutomationRunMonitor::watch('feature-due', Schedule::command('features:apply-due')->everyMinute()->withoutOverlapping(5));



/**
 * Read-only publication inventory. Safe for an operator to run in production,
 * unlike QA seeders, moderating commands or content cleanup scripts.
 */
Artisan::command('marketplace:readiness-audit {--json : Machine-readable report} {--strict : Exit 2 when editorial review is needed}', function (): int {
    $report = \App\Support\MarketplaceReadinessAudit::inspect();

    if ($this->option('json')) {
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    } else {
        $this->info('Bambodia public content readiness: '.$report['status']);
        foreach ($report['counts'] as $name => $count) {
            $this->line($name.'='.$count);
        }
        foreach ($report['preview_markers'] as $name => $count) {
            $this->line('preview_markers.'.$name.'='.$count);
        }
        foreach ($report['samples'] as $sample) {
            $this->warn($sample['kind'].' '.$sample['public_id'].': '.$sample['title']);
        }
        foreach ($report['notices'] as $notice) {
            $this->warn($notice['code'].': '.$notice['message']);
        }
        if ($report['sample_truncated']) {
            $this->warn('Only the first 25 marked public records are shown; totals include all matches.');
        }
        $this->line('No records were changed.');
    }

    return $this->option('strict') && $report['status'] !== 'pass' ? 2 : 0;
})->purpose('Report publicly visible preview titles and Knowledge Base readiness; never modify content');


/**
 * Read-only owner/dependency assessment for published preview-marked inventory.
 * This command never withdraws, updates, archives or deletes marketplace data.
 */
Artisan::command('marketplace:preview-review {--json : Print a structured review report} {--strict : Return 2 when any preview item requires manual review}', function (): int {
    $report = \App\Support\PreviewContentReview::inspect();

    if ($this->option('json')) {
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    } else {
        $this->info('Marketplace preview review: '.$report['status']);
        foreach ($report['counts'] as $name => $count) {
            $this->line($name.'='.$count);
        }
        foreach ($report['records'] as $record) {
            $this->warn($record['kind'].' '.$record['public_id'].' '.$record['review_status']);
        }
        if ($report['sample_truncated']) {
            $this->warn('Only the first 50 records were included; totals cover all public preview records.');
        }
        $this->line('No listing, job, customer, file or publication record was changed.');
    }

    return $this->option('strict') && $report['status'] !== 'no_preview_markers' ? 2 : 0;
})->purpose('Read-only review of public preview item ownership, media and customer activity');

Artisan::command('commerce:reconcile-qr', function (): int {
    if (! config('commerce.enabled')) {
        return 0;
    }

    $controller = app(\App\Http\Controllers\CommercePaymentController::class);
    $failures = 0;
    // Prioritize recent bills. Older unresolved cases remain accessible on the order.
    \App\Models\CommercePayment::query()->whereIn('provider', \App\Models\CommercePayment::QR_PROVIDERS)
        ->where('status', 'checkout_open')->where('qr_expires_at', '>=', now()->subDay())
        ->when(app()->environment('production'), fn ($query) => $query->where('live_mode', true))
        ->oldest('updated_at')->limit(60)->get()->each(function ($payment) use ($controller, &$failures): void {
            try {
                $controller->reconcile($payment);
            } catch (\Throwable) {
                // The order still awaits verification and will be retried on a later run.
                $failures++;
            } finally {
                \App\Models\CommercePayment::query()->whereKey($payment->id)->where('status', 'checkout_open')
                    ->update(['updated_at' => now()]);
            }
        });
    if ($failures) {
        $this->warn("QR reconciliation failures: {$failures}.");
    }

    return $failures ? 1 : 0;
})->purpose('Verify open ABA and Bakong bills through the provider');

AutomationRunMonitor::watch('commerce-qr', Schedule::command('commerce:reconcile-qr')->everyMinute()->withoutOverlapping()->runInBackground());

Artisan::command('commerce:renew-bakong-token {--sandbox-early : Try renewal before expiry in Sandbox only}', function (): int {
    if (! config('commerce.enabled')) {
        return 0;
    }

    $sandboxEarly = (bool) $this->option('sandbox-early');
    $renewal = app(\App\Support\BakongTokenRenewal::class);
    $failed = false;
    foreach ($sandboxEarly ? [false] : [false, true] as $live) {
        $result = $renewal->run($live, $sandboxEarly);
        $this->line(($live ? 'Bakong Production' : 'Bakong Sandbox').' · '.$result);
        $failed = $failed || $result === 'renewal failed' || ($sandboxEarly && $result !== 'renewed');
    }

    return $failed ? 1 : 0;
})->purpose('Renew eligible Bakong tokens and notify administrators of expiring credentials');

AutomationRunMonitor::watch('bakong-renew', Schedule::command('commerce:renew-bakong-token')->everyFiveMinutes()->withoutOverlapping(5)->runInBackground());

Artisan::command('commerce:alert-delayed-delivery', function (): int {
    if (! config('commerce.enabled')) {
        return 0;
    }

    $admins = User::query()->where('role', 'super_admin')->where('account_status', 'active')->pluck('id');
    if ($admins->isEmpty()) {
        return 0;
    }

    $sent = 0;
    $event = 'commerce.delivery.delayed';
    $cutoff = now()->subMinutes(30);
    MarketplaceOrder::query()->deliveryPending()->where('completed_at', '<=', $cutoff)
        ->chunkById(100, function ($orders) use ($admins, $event, $cutoff, &$sent): void {
            foreach ($orders as $pending) {
                $sent += DB::transaction(function () use ($pending, $admins, $event, $cutoff): int {
                    $order = MarketplaceOrder::query()->whereKey($pending->id)->lockForUpdate()->firstOrFail();
                    if (! MarketplaceOrder::query()->whereKey($order->id)->deliveryPending()->where('completed_at', '<=', $cutoff)->exists()) {
                        return 0;
                    }

                    $path = route('dashboard.commerce-operations', ['order' => $order->number], false).'#pending-deliveries';
                    $notified = AccountNotification::query()->where('event', $event)->where('target_path', $path)
                        ->whereIn('user_id', $admins)->pluck('user_id');
                    $recipients = $admins->diff($notified);
                    foreach ($recipients as $admin) {
                        AccountNotification::deliver((int) $admin, $event, 'Paid order awaiting delivery',
                            'This verified order has been waiting for delivery for at least 30 minutes.', $path);
                    }

                    return $recipients->count();
                }, 3);
            }
        });
    $this->info($sent.' delayed delivery notification(s) sent.');

    return 0;
})->purpose('Notify Super Admins once per verified order with delayed delivery');

AutomationRunMonitor::watch('commerce-delivery', Schedule::command('commerce:alert-delayed-delivery')->everyFifteenMinutes()->withoutOverlapping());


Artisan::command('mail:deliver-platform', function (): int {
    if (! \Illuminate\Support\Facades\Schema::hasTable('email_deliveries')) {
        return 0;
    }

    $this->info(app(\App\Support\EmailOutbox::class)->run().' platform email(s) accepted by the mail transport.');

    return 0;
})->purpose('Deliver transactional emails and queued opt-in campaigns');

AutomationRunMonitor::watch('email-delivery', Schedule::command('mail:deliver-platform')->everyMinute()->withoutOverlapping(15)->runInBackground());

Artisan::command('mail:queue-reminders', function (): int {
    if (\Illuminate\Support\Facades\Schema::hasTable('email_deliveries')) {
        \App\Support\EmailReminders::queueDue();
    }

    return 0;
})->purpose('Queue enabled reminders and greetings for eligible subscribers');

AutomationRunMonitor::watch('email-reminders', Schedule::command('mail:queue-reminders')->dailyAt('09:00')->timezone('Asia/Phnom_Penh')->withoutOverlapping());

/**
 * Delete expired private support credentials. Only metadata, never secret
 * payloads, is retained for audit. Requires Laravel scheduler to run.
 */
Artisan::command('support:purge-credentials', function (): int {
    if (! \Illuminate\Support\Facades\Schema::hasTable('support_ticket_credentials')) {
        return 0;
    }

    $n = \App\Models\SupportTicketCredential::query()
        ->whereNotNull('ciphertext')->where('expires_at', '<=', now())
        ->update(['ciphertext' => null, 'revoked_at' => now(), 'updated_at' => now()]);
    $this->info($n.' expired encrypted credential shares erased.');

    return 0;
})->purpose('Cryptographically erase expired temporary ticket credentials');

AutomationRunMonitor::watch('support-credentials', Schedule::command('support:purge-credentials')->hourly()->withoutOverlapping());

// Bounded, private performance work; never cache authenticated HTML or media.
AutomationRunMonitor::watch('previews', Schedule::command('performance:prepare-previews --limit=12 --seconds=45')
    ->everyTenMinutes()->withoutOverlapping(20)->runInBackground());
AutomationRunMonitor::watch('avatar-thumbnails', Schedule::command('performance:prepare-avatars --limit=12 --seconds=30')
    ->everyTenMinutes()->withoutOverlapping(10)->runInBackground());

Artisan::command('performance:sample', function (): int {
    $results=\App\Support\Performance\PublicTiming::sample();
    $this->info(json_encode($results,JSON_THROW_ON_ERROR));
    return collect($results)->every(fn ($r)=>$r['http']===200) ? 0 : 1;
})->purpose('Record guest HTTP performance without retaining response content');

Artisan::command('performance:report {--hours=24}', function (): int {
    $this->info(json_encode(\App\Support\Performance\PublicTiming::report((int)$this->option('hours')),JSON_THROW_ON_ERROR));
    return 0;
})->purpose('Show aggregate public route uptime and response-time percentiles');

AutomationRunMonitor::watch('performance-sample', Schedule::command('performance:sample')->everyFifteenMinutes()->withoutOverlapping(10)->runInBackground());


Artisan::command('vault:prune-uploads', function (): int {
    $this->info(\App\Support\ProductReleaseUpload::prune().' expired private upload sessions removed.');
    return 0;
})->purpose('Remove expired incomplete product release uploads');
Schedule::command('vault:prune-uploads')->hourly()->withoutOverlapping();

Artisan::command('vault:scan-queued', function (): int {
    $this->info(\App\Support\VaultReleaseScreening::processNext() ? 'Queued release screened.' : 'No queued release.');
    return 0;
})->purpose('Screen one queued large private original using real ClamAV');
Schedule::command('vault:scan-queued')->everyMinute()->withoutOverlapping(15)->runInBackground();
