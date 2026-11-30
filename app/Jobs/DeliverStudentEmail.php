<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\StudentEmailSendersExhausted;
use App\Support\Mail\NoStudentMailSender;
use App\Support\Mail\StudentEmailDelivery;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mime\Email;

/**
 * A student email that could not be sent because no sender account was
 * available (all at their daily limit, or none connected). It waits for
 * the daily reset and is sent then; it is never sent through any other
 * mailer. If it is still blocked it waits again, for up to three days.
 */
class DeliverStudentEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 0;

    public int $maxExceptions = 5;

    public function __construct(public string $serializedEmail, public ?int $departmentId) {}

    public static function dispatchLater(Email $email, ?int $departmentId, NoStudentMailSender $reason): void
    {
        static::dispatch(serialize($email), $departmentId)->delay($reason->retryAt);

        if ($departmentId !== null) {
            self::alertAdmins($departmentId, $reason);
        }
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDays(3);
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(StudentEmailDelivery $delivery): void
    {
        $email = unserialize($this->serializedEmail);

        if (! $email instanceof Email) {
            return;
        }

        try {
            $delivery->deliver($email, $this->departmentId);
        } catch (NoStudentMailSender $exception) {
            self::alertAdmins($this->departmentId, $exception);
            $this->release((int) max(60, now()->diffInSeconds($exception->retryAt, false)));
        }
    }

    /**
     * One bell alert per department per day, to its Admin Officers. When
     * the department is null (a system email with no department context),
     * no bell is sent — the failure is logged by MailFailure.
     */
    private static function alertAdmins(?int $departmentId, NoStudentMailSender $reason): void
    {
        if ($departmentId === null) {
            return;
        }

        if (! Cache::add("student-email-alert.{$departmentId}.".now()->toDateString(), true, now()->addDay())) {
            return;
        }

        Notification::send(User::adminOfficersInDepartment($departmentId), new StudentEmailSendersExhausted($reason->limitReached));
    }
}
