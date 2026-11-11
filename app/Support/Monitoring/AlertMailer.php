<?php

namespace App\Support\Monitoring;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\SystemAlert;
use App\Models\User;
use App\Notifications\SystemAlertEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Decides which alerts are emailed and when:
 *  - critical: straight away, the same alert at most once an hour;
 *  - warning: the same alert at most once a day;
 *  - summary-only types (CSP reports, browser errors, open support
 *    requests, Insights rebuild results) and everything still open: the
 *    8 AM daily summary.
 */
class AlertMailer
{
    /**
     * Emails every critical and warning alert that is due. Returns how many
     * alerts were sent.
     */
    public static function sendDue(): int
    {
        $recipients = self::recipients();

        if ($recipients === null) {
            return 0;
        }

        $sendable = SystemAlert::query()->unresolved()->whereNotIn('type', self::summaryOnlyTypes());

        $critical = (clone $sendable)
            ->where('severity', AlertSeverity::Critical->value)
            ->where(fn (Builder $query) => $query->whereNull('last_emailed_at')
                ->orWhere('last_emailed_at', '<', now()->subMinutes((int) config('monitoring.email.critical_cooldown_minutes'))))
            ->get();

        $warning = (clone $sendable)
            ->where('severity', AlertSeverity::Warning->value)
            ->where(fn (Builder $query) => $query->whereNull('last_emailed_at')
                ->orWhere('last_emailed_at', '<', now()->subMinutes((int) config('monitoring.email.warning_cooldown_minutes'))))
            ->get();

        $sent = 0;

        foreach ([['urgent', $critical], ['warning', $warning]] as [$kind, $alerts]) {
            if ($alerts->isEmpty()) {
                continue;
            }

            try {
                Notification::send($recipients, new SystemAlertEmail($kind, self::rows($alerts)));
            } catch (Throwable) {
                continue;
            }

            SystemAlert::query()->whereIn('id', $alerts->modelKeys())->update(['last_emailed_at' => now()]);
            $sent += $alerts->count();
        }

        return $sent;
    }

    /**
     * Emails straight away that an alert marked as fixed has happened again,
     * whatever its severity or normal schedule.
     */
    public static function sendRegression(SystemAlert $alert): void
    {
        try {
            $recipients = self::recipients();

            if ($recipients === null) {
                return;
            }

            Notification::send($recipients, new SystemAlertEmail('regression', self::rows(collect([$alert]))));
            $alert->forceFill(['last_emailed_at' => now()])->save();
        } catch (Throwable) {
            // Never let monitoring break what it watches.
        }
    }

    /**
     * Emails the daily summary of everything open. Returns false when there
     * was nothing to say or nobody to tell.
     */
    public static function sendDailySummary(): bool
    {
        $recipients = self::recipients();

        if ($recipients === null) {
            return false;
        }

        $open = SystemAlert::query()->unresolved()
            ->orderByRaw('severity = ? desc', [AlertSeverity::Critical->value])
            ->latest('last_seen_at')
            ->get();
        $resolved = SystemAlert::query()->where('resolved_at', '>=', now()->subDay())->count();

        if ($open->isEmpty() && $resolved === 0) {
            return false;
        }

        Notification::send($recipients, new SystemAlertEmail('summary', self::rows($open), $resolved));

        return true;
    }

    /**
     * @return list<AlertType>
     */
    public static function summaryOnlyTypes(): array
    {
        return array_values(array_filter(AlertType::cases(), fn (AlertType $type) => $type->isSummaryOnly()));
    }

    /**
     * @param  Collection<int, SystemAlert>  $alerts
     * @return list<array{label: string, summary: string, occurrences: int, critical: bool}>
     */
    private static function rows(Collection $alerts): array
    {
        $rows = [];

        foreach ($alerts as $alert) {
            $rows[] = [
                'label' => $alert->type->label(),
                'summary' => $alert->summary,
                'occurrences' => $alert->occurrences,
                'critical' => $alert->isCritical(),
            ];
        }

        return $rows;
    }

    /**
     * Active Super Admins, or the fallback address from the environment.
     *
     * @return Collection<int, User>|AnonymousNotifiable|null
     */
    private static function recipients(): Collection|AnonymousNotifiable|null
    {
        $admins = User::query()->role(RoleName::SuperAdmin->value)->where('status', UserStatus::Active)->get();

        if ($admins->isNotEmpty()) {
            return $admins;
        }

        $fallback = config('monitoring.recipients_fallback');

        return is_string($fallback) && $fallback !== '' ? Notification::route('mail', $fallback) : null;
    }
}
