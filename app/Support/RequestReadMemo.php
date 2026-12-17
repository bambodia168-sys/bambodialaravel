<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Request;

/**
 * Read-only public configuration snapshot, owned by a single HTTP request.
 * No persistent cache, no global/static data, and no authorization decisions.
 */
final class RequestReadMemo
{
    private array $values = [];

    public static function begin(Request $request): void
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            $request->attributes->set(self::class, new self);
        }
    }

    public static function end(Request $request): void
    {
        $request->attributes->remove(self::class);
    }

    public static function remember(string $key, Closure $load, ?Closure $uncached = null): mixed
    {
        $request = app()->bound('request') ? app('request') : null;
        $memo = $request instanceof Request ? $request->attributes->get(self::class) : null;
        if (! $memo instanceof self) {
            return ($uncached ?? $load)();
        }

        if (! array_key_exists($key, $memo->values)) {
            $memo->values[$key] = $load();
        }

        return $memo->values[$key];
    }
}
