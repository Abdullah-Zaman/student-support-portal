<?php

namespace App\Support\Monitoring;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\SystemAlert;
use App\Models\User;
use App\Notifications\SystemAlertEmail;
use App\Support\Mail\MailFailure;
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
 *    8 PM daily summary.
 */
class AlertMailer
{
    /**
     * Emails every critical and warning alert that is due. Returns how many
     * alerts were sent; a mail failure is logged and counts as none sent.
     */
    public static function sendDue(): int
    {
        try {
            return self::attemptDue();
        } catch (Throwable $exception) {
            MailFailure::report('monitoring alerts', $exception);

            return 0;
        }
    }

    private static function attemptDue(): int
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
            } catch (Throwable $exception) {
                MailFailure::report("{$kind} monitoring alert", $exception);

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
        } catch (Throwable $exception) {
            // Never let monitoring break what it watches.
            MailFailure::report('monitoring regression alert', $exception);
        }
    }

    /**
     * Emails the daily summary of everything open. Returns false when there
     * was nothing to say, nobody to tell, or the email could not be sent
     * (logged, so the scheduled command itself never fails on mail).
     */
    public static function sendDailySummary(): bool
    {
        try {
            return self::attemptDailySummary();
        } catch (Throwable $exception) {
            MailFailure::report('monitoring daily summary', $exception);

            return false;
        }
    }

    private static function attemptDailySummary(): bool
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
     * The address in MONITORING_ALERT_EMAIL when set, otherwise the active Super Admins.
     *
     * @return Collection<int, User>|AnonymousNotifiable|null
     */
    private static function recipients(): Collection|AnonymousNotifiable|null
    {
        $configured = config('monitoring.recipients_fallback');

        if (is_string($configured) && $configured !== '') {
            return Notification::route('mail', $configured);
        }

        $admins = User::query()->role(RoleName::SuperAdmin->value)->where('status', UserStatus::Active)->get();

        return $admins->isNotEmpty() ? $admins : null;
    }
}
