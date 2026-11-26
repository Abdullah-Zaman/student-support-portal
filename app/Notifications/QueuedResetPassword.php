<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The framework's password reset email, sent from the queue so the mail
 * server is never contacted inside the forgot-password request. Its
 * content comes from ResetPassword::toMailUsing() in AppServiceProvider.
 *
 * Encrypted on the queue: the job carries the plain reset token, which
 * must never sit readable in the jobs or failed_jobs tables.
 */
class QueuedResetPassword extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
}
