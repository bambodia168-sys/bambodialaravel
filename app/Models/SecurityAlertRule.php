<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class SecurityAlertRule extends Model
{
    /**
     * Events are already recorded in the existing audit ledger; this is not
     * a malware scanner or a claim that activity is necessarily malicious.
     */
    public const MONITORED_EVENTS = [
        'auth.login.failed' => 'Failed sign-in attempts',
        'auth.two_factor.challenge.failed' => 'Failed two-factor challenges',
        'user.role.changed' => 'Account role changes',
        'developer.token.created' => 'Developer API tokens created',
        'security.turnstile.status.changed' => 'Bot protection settings changed',
        'security.turnstile.removed' => 'Bot protection disconnected',
        'security.bot.rejection_surge' => 'Bot challenge rejection surge',
        'security.bot.registration_surge' => 'Bot registration rejection surge',
        'security.bot.provider_issue' => 'Bot provider or credential issues',
        'security.bot.integrity_mismatch' => 'Bot hostname or action mismatches',
        'security.waf.connection.failed' => 'Cloudflare WAF provider connection lost',
        'security.waf.visibility_lost' => 'Cloudflare WAF inventory visibility lost',
        'security.waf.rules.changed' => 'Cloudflare WAF configuration changed',
        'security.waf.block_sample' => 'Cloudflare WAF high observed block sample',
        'security.waf.disconnected' => 'Cloudflare WAF monitoring disconnected',
        'feature.flag.changed' => 'Operational feature state changed',
        'feature.flag.schedule.skipped' => 'Scheduled feature change skipped',
        'cloud.upload_mode.changed' => 'Cloud upload destination changed',
        'user.account.invalidated' => 'Account verification invalidated',
        'auth.two_factor.disabled' => 'Two-factor authentication disabled',
        'auth.two_factor.authenticator.removed' => 'Authenticator device removed',
        'auth.passkey.removed' => 'Passkey removed',
        'auth.social.disconnected' => 'External sign-in disconnected',
        'user.password.reset' => 'Administrator password reset',
        'user.status.changed' => 'Account state changed',
        'user.account.revoked' => 'Account verification revoked',
        'developer.token.revoked' => 'Developer API token revoked',
        'support.credential.revealed' => 'Support credential accessed',
        'vault.malware.infected' => 'Vault malware detection',
        'vault.malware.error' => 'Vault malware scan error',
        'security.alert.rule.deleted' => 'Security alert rule deleted',
        'cloud.connection.deleted' => 'Cloud connection removed',
    ];

    public const WINDOWS = [5, 15, 60, 240];
    public const COOLDOWNS = [15, 60, 240, 1440];

    protected $fillable = [
        'name','event','threshold','window_minutes','cooldown_minutes',
        'is_enabled','last_checked_at','last_triggered_at',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'threshold' => 'integer',
            'window_minutes' => 'integer',
            'cooldown_minutes' => 'integer',
            'last_checked_at' => 'datetime',
            'last_triggered_at' => 'datetime',
        ];
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(SecurityAlert::class);
    }
}

