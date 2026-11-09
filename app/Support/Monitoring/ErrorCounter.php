<?php

namespace App\Support\Monitoring;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Counts server-side errors per hour in the cache, so the error rate can be
 * compared with the same hours yesterday without storing a row per error.
 */
class ErrorCounter
{
    public static function hit(): void
    {
        try {
            $key = self::keyFor(now());

            Cache::add($key, 0, now()->addHours(50));
            Cache::increment($key);
        } catch (Throwable) {
            // Never let monitoring break what it watches.
        }
    }

    /**
     * Errors in the given number of whole hours ending at the current hour.
     */
    public static function lastHours(int $hours, int $daysAgo = 0): int
    {
        $total = 0;
        $end = now()->subDays($daysAgo);

        for ($i = 0; $i < $hours; $i++) {
            $total += (int) Cache::get(self::keyFor($end->subHours($i)), 0);
        }

        return $total;
    }

    private static function keyFor(CarbonInterface $moment): string
    {
        return 'monitoring:errors:'.$moment->format('YmdH');
    }
}
