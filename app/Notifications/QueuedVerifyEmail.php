<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The framework's verification email, sent from the queue so the mail
 * server is never contacted inside the registration or resend request.
 * Its content comes from VerifyEmail::toMailUsing() in AppServiceProvider.
 * Encrypted on the queue, like QueuedResetPassword.
 */
class QueuedVerifyEmail extends VerifyEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;
}
