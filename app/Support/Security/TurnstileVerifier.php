<?php

namespace App\Support\Security;

use App\Models\TurnstileBotProtection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class TurnstileVerifier
{
    private const VERIFY_URL='https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public static function verifyToken(TurnstileBotProtection $config, Request $request, string $action): bool
    {
        return self::verifyOutcome($config,$request,$action)==='verified';
    }

    public static function verifyOutcome(TurnstileBotProtection $config, Request $request, string $action): string
    {
        $providerAttempt=false;
        $started=hrtime(true);
        $outcome=self::evaluate($config,$request,$action,$providerAttempt);
        BotProtectionTelemetry::record($action,$outcome,$providerAttempt?(int)((hrtime(true)-$started)/1000000):null);
        return $outcome;
    }

    private static function evaluate(TurnstileBotProtection $config, Request $request, string $action, bool &$providerAttempt): string
    {
        if (! isset(BotProtectionTelemetry::ACTIONS[$action])) {
            return 'configuration_error';
        }
        $token=$request->input('cf-turnstile-response');
        if ($token===null || $token==='') {
            return 'missing_token';
        }
        if (! is_string($token) || strlen($token)>2048) {
            return 'invalid_token';
        }

        try {
            $providerAttempt=true;
            $response=Http::asForm()->withoutRedirecting()->connectTimeout(3)->timeout(6)->post(self::VERIFY_URL,[
                'secret'=>$config->secret_key,
                'response'=>$token,
                // Never transmit the remote IP; never log the response or token.
            ]);
            if (! $response->successful()) {
                return 'provider_unavailable';
            }
            $payload=$response->json();
            if (! is_array($payload) || ! is_bool($payload['success']??null)) {
                return 'provider_unavailable';
            }
            if (! $payload['success']) {
                $codes=is_array($payload['error-codes']??null)?$payload['error-codes']:[];
                if (in_array('missing-input-secret',$codes,true) || in_array('invalid-input-secret',$codes,true)) {
                    return 'configuration_error';
                }
                if (in_array('internal-error',$codes,true)) {
                    return 'provider_unavailable';
                }
                if (in_array('timeout-or-duplicate',$codes,true)) {
                    return 'expired_or_duplicate';
                }
                if (in_array('invalid-input-response',$codes,true) || in_array('missing-input-response',$codes,true)) {
                    return 'invalid_token';
                }
                return 'provider_rejected';
            }
            $host=parse_url((string)config('app.url'), PHP_URL_HOST);
            if (! is_string($host) || $host==='') {
                return 'configuration_error';
            }
            if (! is_string($payload['hostname']??null) || strcasecmp($payload['hostname'],$host)!==0) {
                return 'hostname_mismatch';
            }
            if (($payload['action']??null)!==$action) {
                return 'action_mismatch';
            }
            return 'verified';
        } catch (\Throwable) {
            // Never silently bypass a provider failure on an enabled action.
            return 'provider_unavailable';
        }
    }

    public static function enforce(Request $request, string $action): void
    {
        $config=TurnstileBotProtection::forAction($action);
        if (! $config) return;
        if (! self::verifyToken($config,$request,$action)) {
            throw ValidationException::withMessages([
                'turnstile'=>'Security verification failed or expired. Complete the check and try again.',
            ]);
        }
    }
}
