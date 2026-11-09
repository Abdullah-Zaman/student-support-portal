<?php

namespace App\Support\Monitoring;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * A cheap "how many times in the last N minutes" counter kept in the cache,
 * so noisy events (failed logins, 403s, rate limits) cost one cache write
 * and never a database row until a threshold is crossed.
 */
class WindowCounter
{
    /**
     * Adds one hit and returns the count in the current window, or 0 when
     * the cache is unavailable.
     */
    public static function hit(string $key, int $windowMinutes): int
    {
        try {
            $cacheKey = 'monitoring:counter:'.$key;

            Cache::add($cacheKey, 0, now()->addMinutes($windowMinutes));

            return (int) Cache::increment($cacheKey);
        } catch (Throwable) {
            return 0;
        }
    }
}
