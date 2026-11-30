<?php

namespace App\Support\Mail;

use App\Models\StudentMailSender;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Picks which of a department's sender accounts sends the next student
 * email: the active, connected account that has sent the least today and
 * is still under its daily limit. The pick and the count are one atomic
 * step under a row lock, so several workers never overshoot a limit.
 */
class StudentMailSenderPool
{
    /**
     * Reserve one send on an account, or null when none can send now.
     * When $departmentId is null, any active sender across all departments
     * is eligible (used for staff notifications and system alerts that
     * have no department context).
     *
     * @param  array<int, int>  $excludeIds  accounts already tried for this email
     */
    public function reserve(?int $departmentId, array $excludeIds = []): ?StudentMailSender
    {
        return DB::transaction(function () use ($departmentId, $excludeIds): ?StudentMailSender {
            $sender = StudentMailSender::query()
                ->when($departmentId !== null, fn ($query) => $query->where('department_id', $departmentId))
                ->where('is_active', true)
                ->where('needs_reconnect', false)
                ->whereNotIn('id', $excludeIds)
                ->lockForUpdate()
                ->get()
                ->filter(fn (StudentMailSender $candidate) => $candidate->remainingToday() > 0)
                ->sort(fn (StudentMailSender $a, StudentMailSender $b) => [$a->sentTodayCount(), $a->id] <=> [$b->sentTodayCount(), $b->id])
                ->first();

            if ($sender === null) {
                return null;
            }

            $sender->forceFill(['sent_today' => $sender->sentTodayCount() + 1, 'sent_on' => now()->toDateString()])->save();

            return $sender;
        });
    }

    /**
     * Give back a reservation when the email was not sent after all.
     */
    public function release(StudentMailSender $sender): void
    {
        DB::transaction(function () use ($sender): void {
            $fresh = StudentMailSender::query()->lockForUpdate()->find($sender->id);

            if ($fresh !== null && $fresh->sentTodayCount() > 0) {
                $fresh->forceFill(['sent_today' => $fresh->sentTodayCount() - 1])->save();
            }
        });
    }

    /**
     * Mark an account as full for today (Google said it cannot send more).
     */
    public function exhaust(StudentMailSender $sender): void
    {
        $sender->forceFill(['sent_today' => max($sender->daily_limit, $sender->sentTodayCount()), 'sent_on' => now()->toDateString()])->save();
    }

    /**
     * Why nothing can send right now, with the time to try again: after
     * the daily reset when accounts are only full, soon when none is usable.
     */
    public function unavailable(?int $departmentId): NoStudentMailSender
    {
        $hasUsable = StudentMailSender::query()
            ->when($departmentId !== null, fn ($query) => $query->where('department_id', $departmentId))
            ->where('is_active', true)
            ->where('needs_reconnect', false)
            ->exists();

        return new NoStudentMailSender($hasUsable, $hasUsable ? self::nextResetAt() : now()->addMinutes(30));
    }

    /**
     * The daily counts restart at midnight in the app timezone.
     */
    public static function nextResetAt(): CarbonInterface
    {
        return now()->addDay()->startOfDay()->addMinute();
    }
}
