<?php

namespace App\Listeners;

use App\Enums\EmailLogStatus;
use App\Jobs\DeliverStudentEmail;
use App\Models\Application;
use App\Models\EmailLog;
use App\Models\User;
use App\Support\Mail\MailSafetyGuard;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Keeps the email log: a row is created as a message is handed to the mail
 * transport, marked sent when the transport accepts it, and marked failed
 * when the queued job carrying it fails for good. Laravel has no
 * "message failed" mail event, so the failure comes from the queue's
 * JobFailed event. Logging must never break sending an email.
 */
class RecordEmailLog
{
    private const APPLICATION_NO_PATTERN = '/\b[A-Z0-9]{1,10}-\d{4}-\d{6}\b/';

    /** @var list<string> */
    private const EMAIL_JOBS = [SendQueuedNotifications::class, SendQueuedMailable::class, DeliverStudentEmail::class];

    private static ?string $pendingLogId = null;

    /** The uuid of the queue job being processed, so a retry reuses its log row. */
    private static ?string $currentJobUuid = null;

    public function handleJobProcessing(JobProcessing $event): void
    {
        self::$currentJobUuid = $event->job->uuid();
    }

    public function handleJobProcessed(JobProcessed $event): void
    {
        self::$currentJobUuid = null;
    }

    public function handleSending(MessageSending $event): void
    {
        if (MailSafetyGuard::blockedReason() !== null) {
            $this->discardStalePendingLog();

            return;
        }

        try {
            if ($this->reuseLogOfRetriedJob()) {
                return;
            }

            $this->discardStalePendingLog();

            $recipient = $this->firstRecipient($event->message);

            if ($recipient === null) {
                return;
            }

            $user = User::query()->where('email', $recipient)->first();

            $log = EmailLog::query()->create([
                'user_id' => $user?->id,
                'application_id' => $this->applicationFor($event->message, $user)?->id,
                'recipient_email' => $recipient,
                'subject' => Str::limit((string) $event->message->getSubject(), 250, ''),
                'status' => EmailLogStatus::Queued,
                'job_uuid' => self::$currentJobUuid,
            ]);

            self::$pendingLogId = $log->id;
        } catch (Throwable) {
            // The log is a convenience; a logging problem must not stop the email.
        }
    }

    public function handleSent(MessageSent $event): void
    {
        $logId = self::$pendingLogId;
        self::$pendingLogId = null;

        if ($logId === null) {
            return;
        }

        try {
            EmailLog::query()->whereKey($logId)->update([
                'status' => EmailLogStatus::Sent,
                'sent_at' => now(),
                'failure_reason' => null,
            ]);
        } catch (Throwable) {
            // See handleSending().
        }
    }

    /**
     * An attempt failed and the job will be retried: the row stays queued
     * but remembers why, so the log can say why it is retrying.
     */
    public function handleJobExceptionOccurred(JobExceptionOccurred $event): void
    {
        $logId = self::$pendingLogId;

        if ($logId === null || ! in_array($event->job->resolveName(), self::EMAIL_JOBS, true)) {
            return;
        }

        try {
            EmailLog::query()->whereKey($logId)->where('status', EmailLogStatus::Queued)->update([
                'failure_reason' => $this->safeReason($event->exception),
            ]);
        } catch (Throwable) {
            // See handleSending().
        }
    }

    public function handleJobFailed(JobFailed $event): void
    {
        self::$currentJobUuid = null;

        if (! in_array($event->job->resolveName(), self::EMAIL_JOBS, true)) {
            return;
        }

        $logId = self::$pendingLogId;
        self::$pendingLogId = null;

        if ($logId === null) {
            return;
        }

        try {
            EmailLog::query()->whereKey($logId)->update([
                'status' => EmailLogStatus::Failed,
                'failure_reason' => $this->safeReason($event->exception),
            ]);

            Log::warning('Email could not be delivered.', ['email_log_id' => $logId, 'exception' => $event->exception::class]);
        } catch (Throwable) {
            // See handleSending().
        }
    }

    /**
     * A queue job that is retried sends the same email again: its row is
     * reused and its attempt count goes up, even when another worker
     * process picks up the retry.
     */
    private function reuseLogOfRetriedJob(): bool
    {
        if (self::$currentJobUuid === null) {
            return false;
        }

        $log = EmailLog::query()
            ->where('job_uuid', self::$currentJobUuid)
            ->where('status', EmailLogStatus::Queued)
            ->first();

        if ($log === null) {
            return false;
        }

        $log->increment('attempts');
        self::$pendingLogId = $log->id;

        return true;
    }

    /**
     * A send with no queue job that never finished must not leave its earlier attempt behind as a row
     * stuck on "queued".
     */
    private function discardStalePendingLog(): void
    {
        if (self::$pendingLogId !== null) {
            try {
                EmailLog::query()->whereKey(self::$pendingLogId)->where('status', EmailLogStatus::Queued)->delete();
            } catch (Throwable) {
                // See handleSending().
            }
        }

        self::$pendingLogId = null;
    }

    /**
     * A short, fixed reason: the raw error can carry server details or
     * credentials, so it is only ever written to the application log.
     */
    private function safeReason(Throwable $exception): string
    {
        $message = Str::lower($exception->getMessage());

        return match (true) {
            str_contains($message, 'auth'), str_contains($message, '530'), str_contains($message, '535') => 'The mail server refused our login.',
            str_contains($message, 'quota'), str_contains($message, 'limit') => 'The daily sending limit was reached.',
            str_contains($message, 'timed out'), str_contains($message, 'connection') => 'Could not connect to the mail server.',
            str_contains($message, 'recipient'), str_contains($message, '550'), str_contains($message, '553') => 'The recipient address was refused.',
            default => 'The email could not be delivered.',
        };
    }

    private function firstRecipient(Email $message): ?string
    {
        $address = $message->getTo()[0] ?? null;

        return $address instanceof Address ? Str::lower($address->getAddress()) : null;
    }

    /**
     * The application the email is about, found by the application number in
     * its text, and only when it belongs to the recipient student.
     */
    private function applicationFor(Email $message, ?User $user): ?Application
    {
        if ($user?->student === null) {
            return null;
        }

        $text = $message->getTextBody().' '.$message->getHtmlBody().' '.$message->getSubject();

        if (preg_match_all(self::APPLICATION_NO_PATTERN, $text, $matches) < 1) {
            return null;
        }

        return Application::query()
            ->where('student_id', $user->student->id)
            ->whereIn('application_no', array_unique($matches[0]))
            ->first();
    }
}
