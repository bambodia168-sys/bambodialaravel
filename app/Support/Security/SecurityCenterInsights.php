<?php

namespace App\Support\Security;

use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\SecurityAlertRule;
use App\Models\TurnstileBotProtection;
use App\Models\User;
use App\Support\SystemSecurity;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class SecurityCenterInsights
{
    public const PERIODS = ['all'=>'All retained records','24'=>'Past 24 hours','7'=>'Past 7 days','30'=>'Past 30 days','90'=>'Past 90 days'];
    public const CATEGORIES = [
        'auth'=>'Authentication', 'user'=>'Account administration',
        'developer'=>'Developer/API', 'security'=>'Security controls',
        'support'=>'Support', 'vault'=>'File vault', 'cloud'=>'Cloud storage',
    ];

    public static function fromPeriod(string $period, CarbonInterface $now): ?CarbonInterface
    {
        return match ($period) {
            '24' => $now->copy()->subDay(),
            '7', '30', '90' => $now->copy()->subDays((int) $period),
            default => null,
        };
    }

    public static function ruleHealth(SecurityAlertRule $rule, CarbonInterface $now): string
    {
        if (! $rule->is_enabled) return 'Off';
        if (! array_key_exists($rule->event, SecurityAlertRule::MONITORED_EVENTS)) return 'Unsupported event';
        if (! $rule->last_checked_at) return 'Not yet evaluated';
        if ($rule->last_checked_at->lt($now->copy()->subMinutes(5))) return 'Check overdue';
        if ($rule->last_checked_at->gt($now)) return 'Check timestamp inconsistent';
        return 'Recently evaluated';
    }

    public static function signals(CarbonInterface $now): array
    {
        // No invented attack classification: these are observed event counts.
        $types = [
            'auth.login.success'=>'Successful sign-ins',
            'auth.login.failed'=>'Failed sign-ins',
            'auth.two_factor.challenge.failed'=>'Failed 2FA challenges',
            'auth.two_factor.disabled'=>'Authenticator disabled',
            'auth.passkey.removed'=>'Passkey removed',
            'user.role.changed'=>'Role changed',
            'developer.token.created'=>'API token created',
            'developer.token.revoked'=>'API token revoked',
        ];
        $days = [];
        for ($i=6; $i>=0; $i--) {
            $date=$now->copy()->startOfDay()->subDays($i)->toDateString();
            $days[$date]=array_fill_keys(array_keys($types), 0);
        }
        $counts = AuditEvent::query()
            ->whereIn('event', array_keys($types))
            ->whereBetween('created_at', [$now->copy()->startOfDay()->subDays(6), $now])
            ->selectRaw('DATE(created_at) AS event_day, event, COUNT(*) AS total')
            ->groupByRaw('DATE(created_at), event')->get();
        foreach ($counts as $row) {
            if (isset($days[$row->event_day])) $days[$row->event_day][$row->event]=(int) $row->total;
        }

        return ['types'=>$types, 'days'=>$days];
    }

    public static function access(CarbonInterface $now): array
    {
        $administrative = User::query()->whereIn('role', ['super_admin','admin','staff'])->where('account_status','active');
        $totp = fn ($q) => $q->selectRaw('1')->from('user_two_factors')->whereColumn('user_two_factors.user_id','users.id');
        $passkey = fn ($q) => $q->selectRaw('1')->from('passkeys')->whereColumn('passkeys.authenticatable_id','users.id');
        $counts = [
            'administrators'=>(clone $administrative)->count(),
            'totp'=>(clone $administrative)->whereExists($totp)->count(),
            'passkey'=>(clone $administrative)->whereExists($passkey)->count(),
            'without_totp'=>(clone $administrative)->whereNotExists($totp)->count(),
            'unconfirmed_email'=>(clone $administrative)->whereNull('email_verified_at')->count(),
        ];
        // Select only identifying administration metadata and existence flags.
        // Never select authenticator secrets, recovery material or passkey data.
        $accounts = (clone $administrative)->select('id','name','public_id','role','email_verified_at')
            ->selectRaw('EXISTS (SELECT 1 FROM user_two_factors WHERE user_two_factors.user_id = users.id) AS has_totp')
            ->selectRaw('EXISTS (SELECT 1 FROM passkeys WHERE passkeys.authenticatable_id = users.id) AS has_passkey')
            ->orderBy('role')->orderBy('id')->paginate(20, ['*'], 'access_page')->withQueryString();

        $unexpired = ApiToken::query()->whereNull('revoked_at')->where('expires_at','>',$now);
        $usable = (clone $unexpired)->whereHas('owner',fn ($q) => $q->where('role','super_admin')->where('account_status','active'));
        $tokens = [
            'unexpired'=>(clone $unexpired)->count(),
            'eligible_owner'=>(clone $usable)->count(),
            'expiring'=>(clone $usable)->where('expires_at','<=',$now->copy()->addDays(7))->count(),
            'unused'=>(clone $usable)->whereNull('last_used_at')->count(),
            'revoked'=>ApiToken::query()->whereNotNull('revoked_at')->count(),
            'expired'=>ApiToken::query()->whereNull('revoked_at')->where('expires_at','<=',$now)->count(),
        ];
        $tokens['ineligible_owner']=$tokens['unexpired']-$tokens['eligible_owner'];
        $settings=SystemSecurity::states(['passkeys','two_factor_enrollment']);
        // Configuration only, not an external endpoint or WAF test.
        $bot = TurnstileBotProtection::current();
        $cookieSecure = config('session.secure');

        return [
            'accounts'=>$accounts, 'counts'=>$counts, 'tokens'=>$tokens, 'settings'=>$settings,
            'controls'=>[
                'https'=>parse_url((string) config('app.url'),PHP_URL_SCHEME)==='https',
                'debug'=>(bool) config('app.debug'),
                'secure_cookie'=>$cookieSecure === null ? 'Automatic (not explicitly required)' : ($cookieSecure ? 'Required' : 'Not required'),
                'http_only'=>(bool)config('session.http_only'),
                'same_site'=>config('session.same_site') ?? 'Not set',
                'session_encryption'=>(bool)config('session.encrypt'),
                'bot_enabled'=>(bool)($bot?->is_enabled),
                'bot_login'=>(bool)($bot?->is_enabled && $bot?->protect_login),
                'bot_register'=>(bool)($bot?->is_enabled && $bot?->protect_registration),
                'bot_reset'=>(bool)($bot?->is_enabled && $bot?->protect_password_reset),
                'bot_tested_at'=>$bot?->tested_at,
            ],
        ];
    }
}
