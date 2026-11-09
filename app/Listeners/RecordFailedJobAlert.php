<?php

namespace App\Listeners;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Jobs\DeliverStudentEmail;
use App\Jobs\SendCorrespondenceEmail;
use App\Jobs\SendMailboxDraft;
use App\Support\Monitoring\Alerts;
use App\Support\Monitoring\ErrorCounter;
use App\Support\Monitoring\WindowCounter;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobFailed;
use Throwable;

/**
 * Turns a job that has failed for good into an alert. Only the job class is
 * recorded, never its payload or the exception message.
 *
 * A failed staff Gmail send is critical on its own. Student and notification
 * emails are critical only when several fail within a short window; a single
 * one is a warning like any other failed job.
 */
class RecordFailedJobAlert
{
    /** @var list<class-string> */
    private const STAFF_GMAIL_JOBS = [SendCorrespondenceEmail::class, SendMailboxDraft::class];

    /** @var list<class-string> */
    private const EMAIL_JOBS = [DeliverStudentEmail::class, SendQueuedNotifications::class, SendQueuedMailable::class];

    public function handle(JobFailed $event): void
    {
        try {
            $class = $event->job->resolveName();
            $shortName = class_basename($class);

            ErrorCounter::hit();

            if (in_array($class, self::STAFF_GMAIL_JOBS, true)) {
                Alerts::raise(AlertType::StaffGmailSendFailed, AlertSeverity::Critical, $class, "A staff Gmail send failed ({$shortName}).");

                return;
            }

            if (in_array($class, self::EMAIL_JOBS, true)) {
                $count = WindowCounter::hit('email-failures', (int) config('monitoring.email_failures.window_minutes'));

                if ($count >= (int) config('monitoring.email_failures.critical_count')) {
                    Alerts::raise(
                        AlertType::EmailFailures,
                        AlertSeverity::Critical,
                        '',
                        "{$count} emails have failed within ".config('monitoring.email_failures.window_minutes').' minutes.',
                        accumulate: false,
                    );

                    return;
                }
            }

            Alerts::raise(AlertType::FailedJob, AlertSeverity::Warning, $class, "A queued job failed for good ({$shortName}).");
        } catch (Throwable) {
            // Never let monitoring break the queue worker.
        }
    }
}
