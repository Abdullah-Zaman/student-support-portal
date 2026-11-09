<?php

namespace App\Support\Monitoring;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Keeps a small random sample of request durations in five-minute cache
 * buckets and reports the 95th percentile of the recent window. Recording
 * happens after the response is sent and only for a sampled share of
 * requests, so it adds nothing to a page load.
 */
class SlowPageSampler
{
    private const BUCKET_SECONDS = 300;

    public static function shouldSample(): bool
    {
        return mt_rand() / mt_getrandmax() < (float) config('monitoring.slow_pages.sample_rate');
    }

    public static function record(int $milliseconds): void
    {
        try {
            $key = self::bucketKey(now()->getTimestamp());
            $samples = Cache::get($key, []);

            if (count($samples) >= (int) config('monitoring.slow_pages.max_samples_per_bucket')) {
                return;
            }

            $samples[] = $milliseconds;

            Cache::put($key, $samples, now()->addMinutes((int) config('monitoring.slow_pages.window_minutes') + 10));
        } catch (Throwable) {
            // Never let monitoring break a request.
        }
    }

    /**
     * The 95th percentile in milliseconds over the window, or null when
     * there are too few samples to say anything.
     */
    public static function p95(): ?int
    {
        $now = now()->getTimestamp();
        $buckets = (int) ceil((int) config('monitoring.slow_pages.window_minutes') * 60 / self::BUCKET_SECONDS);
        $samples = [];

        for ($i = 0; $i < $buckets; $i++) {
            $samples = [...$samples, ...Cache::get(self::bucketKey($now - $i * self::BUCKET_SECONDS), [])];
        }

        if (count($samples) < (int) config('monitoring.slow_pages.min_samples')) {
            return null;
        }

        sort($samples);

        return (int) $samples[(int) ceil(0.95 * count($samples)) - 1];
    }

    private static function bucketKey(int $timestamp): string
    {
        return 'monitoring:slow:'.intdiv($timestamp, self::BUCKET_SECONDS);
    }
}
