<?php

namespace App\Console\Commands;

use App\Models\AuditEvent;
use App\Models\SecurityAlertRule;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class RecommendedSecurityAlertRules extends Command
{
    protected $signature = 'security:recommended-rules {--apply : Enable existing and add missing recommended rules}';

    protected $description = 'Preview or apply the recommended security monitoring baseline; preserve existing thresholds and alert history';

    // Counts are global audit-event counts, not per-account or per-IP.
    // Cooldowns exceed windows so the same isolated event cannot repeatedly trigger.
    public const BASELINE = [
        'auth.login.failed' => [10, 15, 60],
        'auth.two_factor.challenge.failed' => [5, 15, 60],
        'user.role.changed' => [1, 15, 60],
        'developer.token.created' => [1, 15, 60],
        'security.turnstile.status.changed' => [1, 15, 60],
        'security.turnstile.removed' => [1, 15, 60],
        'security.bot.rejection_surge' => [1, 15, 60],
        'security.bot.registration_surge' => [1, 15, 60],
        'security.bot.provider_issue' => [1, 15, 60],
        'security.bot.integrity_mismatch' => [1, 15, 60],
        'security.waf.connection.failed' => [1, 15, 60],
        'security.waf.visibility_lost' => [1, 15, 60],
        'security.waf.rules.changed' => [1, 15, 60],
        'security.waf.block_sample' => [1, 15, 60],
        'security.waf.disconnected' => [1, 15, 60],
        'feature.flag.changed' => [1, 15, 60],
        'feature.flag.schedule.skipped' => [1, 15, 60],
        'cloud.upload_mode.changed' => [1, 15, 60],
        'user.account.invalidated' => [1, 15, 60],
        'auth.two_factor.disabled' => [1, 15, 60],
        'auth.two_factor.authenticator.removed' => [1, 15, 60],
        'auth.passkey.removed' => [1, 15, 60],
        'auth.social.disconnected' => [1, 15, 60],
        'user.password.reset' => [1, 15, 60],
        'user.status.changed' => [1, 15, 60],
        'user.account.revoked' => [1, 15, 60],
        'developer.token.revoked' => [1, 15, 60],
        'support.credential.revealed' => [1, 15, 60],
        'vault.malware.infected' => [1, 15, 60],
        'vault.malware.error' => [1, 15, 60],
        'security.alert.rule.deleted' => [1, 15, 60],
        'cloud.connection.deleted' => [1, 15, 60],
    ];

    public function handle(): int
    {
        foreach (self::BASELINE as $event => [$threshold, $window, $cooldown]) {
            if (! isset(SecurityAlertRule::MONITORED_EVENTS[$event])
                || $threshold < 1 || $threshold > 100
                || ! in_array($window, SecurityAlertRule::WINDOWS, true)
                || ! in_array($cooldown, SecurityAlertRule::COOLDOWNS, true)) {
                $this->error('Unsupported baseline entry: '.$event);
                return self::FAILURE;
            }
        }

        $apply = (bool) $this->option('apply');

        $result = DB::transaction(function () use ($apply): array {
            $rows = [];
            $counts = ['add'=>0, 'enable'=>0, 'keep'=>0];
            $request = Request::create('/artisan/security/recommended-rules', 'POST');
            foreach (self::BASELINE as $event => [$threshold, $window, $cooldown]) {
                $query = SecurityAlertRule::query()->where('event', $event);
                $existing = ($apply ? $query->lockForUpdate() : $query)->first();
                $action = ! $existing ? 'add' : ($existing->is_enabled ? 'keep' : 'enable');
                $counts[$action]++;
                $rows[] = [
                    $event, $action, $existing?->threshold ?? $threshold,
                    $existing?->window_minutes ?? $window, $existing?->cooldown_minutes ?? $cooldown,
                ];

                if (! $apply || $action === 'keep') {
                    continue;
                }
                if ($existing) {
                    // Keep its name, history and operator-chosen thresholds/cooldown.
                    $existing->update(['is_enabled'=>true]);
                    AuditEvent::record('security.alert.rule.updated', null, $request);
                } else {
                    SecurityAlertRule::query()->create([
                        'name'=>SecurityAlertRule::MONITORED_EVENTS[$event],
                        'event'=>$event, 'threshold'=>$threshold,
                        'window_minutes'=>$window, 'cooldown_minutes'=>$cooldown,
                        'is_enabled'=>true,
                    ]);
                    AuditEvent::record('security.alert.rule.created', null, $request);
                }
            }
            return [$rows,$counts];
        }, 3);

        [$rows,$counts] = $result;
        $this->table(['Event','Action','Threshold','Window (min)','Cooldown (min)'], $rows);
        $this->info(($apply ? 'APPLIED' : 'PREVIEW').': '.$counts['add'].' add, '.$counts['enable'].' enable, '.$counts['keep'].' keep.');
        if (! $apply) {
            $this->line('No changes made. Pass --apply to add or enable the listed rules.');
        }

        return self::SUCCESS;
    }
}
