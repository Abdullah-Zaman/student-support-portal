<?php

namespace App\Support\Monitoring;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Enums\SupportRequestStatus;
use App\Enums\UserStatus;
use App\Models\GoogleAccount;
use App\Models\StudentMailSender;
use App\Models\SupportRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The cheap early-warning checks run every five minutes. Each one is a
 * single small query or a cache read, raises an alert when its threshold is
 * crossed and resolves it again when the condition clears. One failing check
 * never stops the others.
 */
class Checks
{
    public const HEARTBEAT_KEY = 'monitoring:scheduler:heartbeat';

    /**
     * @return list<string> the names of the checks that were run
     */
    public static function runAll(): array
    {
        $checks = [
            'disk' => self::disk(...),
            'queue' => self::queueAge(...),
            'sender quota' => self::senderQuota(...),
            'gmail' => self::gmail(...),
            'support' => self::supportOpen(...),
            'scheduler' => self::scheduler(...),
            'slow pages' => self::slowPages(...),
            'error rate' => self::errorRate(...),
        ];

        foreach ($checks as $check) {
            try {
                $check();
            } catch (Throwable) {
                // One broken check must not stop the rest.
            }
        }

        return array_keys($checks);
    }

    public static function disk(): void
    {
        $path = (string) config('monitoring.disk.path');
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);

        if (! $total || $free === false) {
            return;
        }

        $used = (int) round((1 - $free / $total) * 100);

        self::threshold(
            AlertType::Disk,
            $used,
            (float) config('monitoring.disk.warn_percent'),
            (float) config('monitoring.disk.critical_percent'),
            "The disk is {$used}% full.",
        );
    }

    public static function queueAge(): void
    {
        $oldest = DB::table('jobs')
            ->whereNull('reserved_at')
            ->where('available_at', '<=', now()->getTimestamp())
            ->min('available_at');

        $age = $oldest === null ? 0 : now()->getTimestamp() - (int) $oldest;
        $minutes = (int) floor($age / 60);

        self::threshold(
            AlertType::QueueAge,
            $age,
            (float) config('monitoring.queue_age.warn_seconds'),
            (float) config('monitoring.queue_age.critical_seconds'),
            "The oldest waiting queue job is {$minutes} minute(s) old. The queue worker may be stopped.",
        );
    }

    public static function senderQuota(): void
    {
        $senders = StudentMailSender::query()
            ->where('is_active', true)
            ->where('needs_reconnect', false)
            ->get(['daily_limit', 'sent_today', 'sent_on']);

        if ($senders->isEmpty()) {
            Alerts::clearType(AlertType::SenderQuota);

            return;
        }

        $percents = $senders->map(function (StudentMailSender $sender): float {
            $sentToday = $sender->sent_on?->isToday() ? $sender->sent_today : 0;

            return $sender->daily_limit > 0 ? $sentToday / $sender->daily_limit * 100 : 100.0;
        });

        if ($percents->every(fn (float $percent) => $percent >= 100)) {
            Alerts::raise(AlertType::SenderQuota, AlertSeverity::Critical, '', 'Every student sender account has reached its daily limit.', accumulate: false);

            return;
        }

        $highest = (int) round($percents->max());

        if ($highest >= (int) config('monitoring.sender_quota.warn_percent')) {
            Alerts::raise(AlertType::SenderQuota, AlertSeverity::Warning, '', "A student sender account has used {$highest}% of its daily limit.", accumulate: false);

            return;
        }

        Alerts::clearType(AlertType::SenderQuota);
    }

    public static function gmail(): void
    {
        $brokenStaff = GoogleAccount::query()
            ->where('needs_reconnect', true)
            ->whereHas('user', fn ($user) => $user->where('status', UserStatus::Active))
            ->count();
        $brokenSenders = StudentMailSender::query()->where('is_active', true)->where('needs_reconnect', true)->count();
        $broken = $brokenStaff + $brokenSenders;

        if ($broken > 0) {
            Alerts::raise(AlertType::GmailBroken, AlertSeverity::Critical, '', "{$broken} Gmail connection(s) need to be reconnected ({$brokenStaff} staff, {$brokenSenders} student sender).", accumulate: false);
        } else {
            Alerts::clearType(AlertType::GmailBroken);
        }

        $lifetimeDays = config('monitoring.gmail.refresh_token_lifetime_days');

        if ($lifetimeDays === null || $lifetimeDays === '') {
            Alerts::clearType(AlertType::GmailTokenExpiring);

            return;
        }

        $expiringBefore = now()->subDays((int) $lifetimeDays)->addDays((int) config('monitoring.gmail.warn_days_before_expiry'));
        $expiring = GoogleAccount::query()->where('needs_reconnect', false)->where('connected_at', '<=', $expiringBefore)->count()
            + StudentMailSender::query()->where('is_active', true)->where('needs_reconnect', false)->where('connected_at', '<=', $expiringBefore)->count();

        if ($expiring > 0) {
            Alerts::raise(AlertType::GmailTokenExpiring, AlertSeverity::Warning, '', "{$expiring} Gmail connection(s) are about to expire and should be reconnected.", accumulate: false);
        } else {
            Alerts::clearType(AlertType::GmailTokenExpiring);
        }
    }

    public static function supportOpen(): void
    {
        $open = SupportRequest::query()->where('status', '!=', SupportRequestStatus::Resolved)->count();

        if ($open > 0) {
            Alerts::raise(AlertType::SupportOpen, AlertSeverity::Warning, '', "{$open} Help & Support request(s) are waiting.", accumulate: false);
        } else {
            Alerts::clearType(AlertType::SupportOpen);
        }
    }

    public static function scheduler(): void
    {
        $last = Cache::get(self::HEARTBEAT_KEY);

        if ($last === null) {
            return;
        }

        $age = now()->getTimestamp() - (int) $last;
        $minutes = (int) floor($age / 60);

        self::threshold(
            AlertType::Scheduler,
            $age,
            (float) config('monitoring.scheduler.late_seconds'),
            (float) config('monitoring.scheduler.missed_seconds'),
            "The scheduler last ran {$minutes} minute(s) ago.",
        );
    }

    public static function slowPages(): void
    {
        $p95 = SlowPageSampler::p95();

        if ($p95 === null) {
            Alerts::clearType(AlertType::SlowPages);

            return;
        }

        self::threshold(
            AlertType::SlowPages,
            $p95,
            (float) config('monitoring.slow_pages.warn_p95_ms'),
            (float) config('monitoring.slow_pages.critical_p95_ms'),
            'Slowest 5% of pages take '.number_format($p95 / 1000, 1).' seconds or more.',
        );
    }

    public static function errorRate(): void
    {
        $hours = (int) config('monitoring.error_rate.window_hours');
        $today = ErrorCounter::lastHours($hours);
        $yesterday = ErrorCounter::lastHours($hours, 1);

        if ($today >= (int) config('monitoring.error_rate.min_errors') && $today >= (float) config('monitoring.error_rate.warn_ratio') * max($yesterday, 1)) {
            Alerts::raise(AlertType::ErrorRate, AlertSeverity::Warning, '', "{$today} errors in the last {$hours} hours, against {$yesterday} at the same time yesterday.", accumulate: false);

            return;
        }

        Alerts::clearType(AlertType::ErrorRate);
    }

    /**
     * Records the scheduler heartbeat and pings the external monitor when a
     * URL is configured. The ping never fails the command.
     */
    public static function heartbeat(): void
    {
        Cache::forever(self::HEARTBEAT_KEY, now()->getTimestamp());
        Alerts::clearType(AlertType::Scheduler);

        $url = config('monitoring.healthcheck_ping_url');

        if (! is_string($url) || $url === '') {
            return;
        }

        try {
            Http::timeout(5)->get($url);
        } catch (Throwable) {
            // The external monitor will notice a missing ping itself.
        }
    }

    private static function threshold(AlertType $type, float|int $value, float $warn, float $critical, string $summary): void
    {
        if ($value >= $critical) {
            Alerts::raise($type, AlertSeverity::Critical, '', $summary, accumulate: false);
        } elseif ($value >= $warn) {
            Alerts::raise($type, AlertSeverity::Warning, '', $summary, accumulate: false);
        } else {
            Alerts::clearType($type);
        }
    }
}
