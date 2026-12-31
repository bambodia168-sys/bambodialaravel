<?php

namespace App\Http\Controllers\Api;

use App\Models\MarketplaceListing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class HongguaTrialController
{
    private const DAY = 86400000;

    public function __invoke(Request $request): JsonResponse
    {
        $response = static fn (array $body, int $status = 200): JsonResponse =>
            response()->json($body, $status)->header('Cache-Control', 'private, no-store, max-age=0')
                ->header('Referrer-Policy', 'no-referrer');

        if (!config('honggua.enabled') || !extension_loaded('sodium')
            || (app()->isProduction() && !$request->isSecure())) {
            return $response(['error' => 'unavailable'], 503);
        }
        $secret = base64_decode((string)config('honggua.sign_secret'), true);
        $pepper = base64_decode((string)config('honggua.device_pepper'), true);
        if (!is_string($secret) || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES
            || !is_string($pepper) || strlen($pepper) !== 32 || !Schema::hasTable('honggua_trials')) {
            return $response(['error' => 'unavailable'], 503);
        }
        // Do not put identifiers in URLs, logs, validation exception messages or errors.
        // Reject extra fields: an untrusted client must not set server trial dates.
        $input = $request->json()->all();
        $product = $input['product_id'] ?? null;
        $device = $input['device'] ?? null;
        if (count($input) !== 2 || !is_string($product) || !is_string($device)
            || !preg_match('/^[0-9]{9}$/D', $product)
            || !preg_match('/^[a-f0-9]{64}$/D', $device)) {
            return $response(['error' => 'invalid_request'], 422);
        }
        if ($product !== (string)config('honggua.product_id')
            || !MarketplaceListing::query()->where('public_id', $product)->where('type', 'product')
                ->where('status', 'published')->exists()) {
            return $response(['error' => 'invalid_product'], 404);
        }
        $now = (int)now()->getTimestampMs();
        // Store a server-keyed digest, not the client's identifier, account ID, IP, or raw MachineGuid.
        // Keep this pepper stable across signing-key rotation or a trial could restart.
        $digest = hash_hmac('sha256', $product.':'.$device, $pepper);
        $start = DB::transaction(static function () use ($product, $digest, $now) {
            DB::table('honggua_trials')->insertOrIgnore([
                'product_id' => $product, 'device_digest' => $digest, 'started_at_ms' => $now,
            ]);
            return DB::table('honggua_trials')->where('product_id', $product)
                ->where('device_digest', $digest)->value('started_at_ms');
        }, 3);
        if ($start === null || !is_numeric($start) || (int)$start < 0 || (int)$start > $now) {
            return $response(['error' => 'unavailable'], 503);
        }
        $start = (int)$start;
        $end = $start + 7 * self::DAY;
        $payload = json_encode([
            'v' => 1, 'productId' => $product, 'device' => $device,
            'issuedAt' => $now, 'trialStartedAt' => $start, 'trialEndsAt' => $end,
            'leaseUntil' => min($end, $now + self::DAY),
        ], JSON_THROW_ON_ERROR);
        $enc = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        $signature = sodium_crypto_sign_detached($payload, $secret);
        return $response(['grant' => $enc($payload).'.'.$enc($signature)]);
    }
}
