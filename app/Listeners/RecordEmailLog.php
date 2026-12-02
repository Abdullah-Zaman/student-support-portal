<?php

namespace App\Listeners;

use App\Enums\EmailLogStatus;
use App\Models\Application;
use App\Models\EmailLog;
use App\Models\User;
use App\Support\Mail\MailSafetyGuard;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Queue\Events\JobFailed;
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

    private static ?string $pendingLogId = null;

    public function handleSending(MessageSending $event): void
    {
        self::$pendingLogId = null;

        if (MailSafetyGuard::blockedReason() !== null) {
            return;
        }

        try {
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

    public function handleJobFailed(JobFailed $event): void
    {
        $logId = self::$pendingLogId;
        self::$pendingLogId = null;

        if ($logId === null) {
            return;
        }

        try {
            EmailLog::query()->whereKey($logId)->update([
                'status' => EmailLogStatus::Failed,
                'failure_reason' => Str::limit($event->exception->getMessage(), 500),
            ]);
        } catch (Throwable) {
            // See handleSending().
        }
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
