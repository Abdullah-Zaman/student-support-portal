<?php

namespace App\Support\Monitoring;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\SystemAlert;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The one way to raise and clear alerts. It never throws: monitoring must
 * not be able to break the request, job or command it is watching.
 */
class Alerts
{
    public const DASHBOARD_CACHE_KEY = 'monitoring:needs-attention';

    /**
     * Records an alert, or refreshes the one with the same type and key.
     * Event streams accumulate occurrences; a periodic check passes
     * $accumulate = false so a standing condition is not counted again at
     * every run. A higher severity replaces a lower one; a resolved alert
     * that comes back is reopened.
     */
    public static function raise(AlertType $type, AlertSeverity $severity, string $key, string $summary, int $count = 1, bool $accumulate = true): void
    {
        try {
            $fingerprint = self::fingerprint($type, $key);
            $summary = self::sanitize($summary);
            $alert = SystemAlert::query()->where('fingerprint', $fingerprint)->first();

            if ($alert === null) {
                SystemAlert::query()->create([
                    'type' => $type,
                    'fingerprint' => $fingerprint,
                    'severity' => $severity,
                    'summary' => $summary,
                    'occurrences' => max(1, $count),
                    'first_seen_at' => now(),
                    'last_seen_at' => now(),
                ]);
            } else {
                $reopened = $alert->resolved_at !== null;

                $alert->forceFill([
                    'severity' => $reopened || $severity->rank() >= $alert->severity->rank() ? $severity : $alert->severity,
                    'summary' => $summary,
                    'occurrences' => $reopened ? max(1, $count) : ($accumulate ? $alert->occurrences + $count : $alert->occurrences),
                    'first_seen_at' => $reopened ? now() : $alert->first_seen_at,
                    'last_seen_at' => now(),
                    'resolved_at' => null,
                    'resolution' => null,
                    'resolved_by' => null,
                    'reopened_count' => $reopened ? $alert->reopened_count + 1 : $alert->reopened_count,
                    'reopened_at' => $reopened ? now() : $alert->reopened_at,
                ])->save();

                if ($reopened) {
                    AlertMailer::sendRegression($alert);
                }
            }

            Cache::forget(self::DASHBOARD_CACHE_KEY);
        } catch (Throwable) {
            // Never let monitoring break what it watches.
        }
    }

    /**
     * Resolves one alert because its condition has cleared.
     */
    public static function clear(AlertType $type, string $key = ''): void
    {
        self::resolveWhere(SystemAlert::query()->where('fingerprint', self::fingerprint($type, $key)), 'auto');
    }

    /**
     * Resolves every open alert of a type because the condition has cleared.
     */
    public static function clearType(AlertType $type): void
    {
        self::resolveWhere(SystemAlert::query()->where('type', $type->value), 'auto');
    }

    /**
     * Resolves event alerts that have been quiet for the configured time.
     * Checked types are never touched here: their own check resolves them.
     */
    public static function clearQuietEvents(): void
    {
        $quietBefore = now()->subHours((int) config('monitoring.retention.event_quiet_hours'));
        $types = collect(AlertType::cases())->reject(fn (AlertType $type) => $type->isChecked());

        foreach ([[true, 'quiet'], [false, 'auto']] as [$quietResolving, $resolution]) {
            self::resolveWhere(
                SystemAlert::query()
                    ->whereIn('type', $types->filter(fn (AlertType $type) => $type->isQuietResolving() === $quietResolving)->map(fn (AlertType $type) => $type->value)->all())
                    ->where('last_seen_at', '<', $quietBefore),
                $resolution,
            );
        }
    }

    /**
     * Resolves one alert by hand, from the dashboard.
     */
    public static function resolveManually(SystemAlert $alert): void
    {
        self::resolveWhere(SystemAlert::query()->whereKey($alert->id), 'manual', Auth::id());
    }

    /**
     * Puts a manually resolved alert back to open (the Undo of a manual resolve).
     */
    public static function reopenManually(SystemAlert $alert): void
    {
        $reopened = SystemAlert::query()
            ->whereKey($alert->id)
            ->where('resolution', 'manual')
            ->update(['resolved_at' => null, 'resolution' => null, 'resolved_by' => null, 'updated_at' => now()]);

        if ($reopened > 0) {
            Cache::forget(self::DASHBOARD_CACHE_KEY);
        }
    }

    public static function deleteOldResolved(): int
    {
        return SystemAlert::query()
            ->whereNotNull('resolved_at')
            ->where('resolved_at', '<', now()->subDays((int) config('monitoring.retention.resolved_days')))
            ->delete();
    }

    public static function fingerprint(AlertType $type, string $key): string
    {
        return sha1($type->value.'|'.$key);
    }

    /**
     * Removes anything that could identify a person or unlock an account
     * before a message is stored or emailed: addresses, tokens, long
     * numbers and query strings.
     */
    public static function sanitize(string $text): string
    {
        $text = preg_replace('/[\w.+-]+@[\w-]+(\.[\w-]+)+/u', '[email]', $text) ?? '';
        $text = preg_replace('/\?\S*/', '', $text) ?? '';
        $text = preg_replace('/\b(bearer|token|password|secret)\b\S*/i', '[removed]', $text) ?? '';
        $text = preg_replace('/[A-Za-z0-9_\-+\/=]{24,}/', '[token]', $text) ?? '';
        $text = preg_replace('/\d{6,}/', '[number]', $text) ?? '';
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');

        return mb_substr($text, 0, 200);
    }

    /**
     * @param  Builder<SystemAlert>  $query
     */
    private static function resolveWhere(Builder $query, string $resolution, int|string|null $resolvedBy = null): void
    {
        try {
            $updated = $query->whereNull('resolved_at')->update([
                'resolved_at' => now(),
                'resolution' => $resolution,
                'resolved_by' => $resolvedBy,
                'updated_at' => now(),
            ]);

            if ($updated > 0) {
                Cache::forget(self::DASHBOARD_CACHE_KEY);
            }
        } catch (Throwable) {
            // Never let monitoring break what it watches.
        }
    }
}
