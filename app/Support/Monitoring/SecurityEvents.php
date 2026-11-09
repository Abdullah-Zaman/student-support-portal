<?php

namespace App\Support\Monitoring;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;

/**
 * Turns noisy security signals into alerts only when a threshold is crossed
 * inside a time window. Each hit is one cache write; the database is touched
 * only once the threshold is reached. Addresses are never stored: the key
 * uses a hash and the summary says only how many.
 */
class SecurityEvents
{
    public static function failedLogin(?string $ip): void
    {
        self::count(AlertType::FailedLogins, 'failed_logins', 'ip:'.sha1((string) $ip), fn (int $count, int $minutes) => "{$count} failed logins from one address within {$minutes} minutes.");
    }

    public static function rateLimited(?string $ip): void
    {
        self::count(AlertType::RateLimited, 'rate_limited', 'ip:'.sha1((string) $ip), fn (int $count, int $minutes) => "{$count} requests from one address were rate limited within {$minutes} minutes.");
    }

    public static function forbidden(?int $userId, ?string $ip): void
    {
        $who = $userId !== null ? 'user:'.$userId : 'ip:'.sha1((string) $ip);

        self::count(AlertType::RepeatedForbidden, 'forbidden', $who, fn (int $count, int $minutes) => "{$count} forbidden (403) responses for one visitor within {$minutes} minutes.");
    }

    /**
     * @param  callable(int, int): string  $summary
     */
    private static function count(AlertType $type, string $setting, string $who, callable $summary): void
    {
        $limit = (int) config("monitoring.security.{$setting}.count");
        $minutes = (int) config("monitoring.security.{$setting}.window_minutes");
        $count = WindowCounter::hit("{$setting}:{$who}", $minutes);

        if ($count >= $limit) {
            Alerts::raise($type, AlertSeverity::Warning, $who, $summary($count, $minutes), accumulate: false);
        }
    }
}
