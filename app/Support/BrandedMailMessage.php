<?php

namespace App\Support;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Applies the department's branding to an outgoing notification mail
 * message: a subject prefix and a closing note that this is an automated
 * email. No Reply-To address is set, so a reply goes to the sender only.
 */
class BrandedMailMessage
{
    public static function finalize(MailMessage $message, string $subject): MailMessage
    {
        return $message
            ->subject(config('mail.subject_prefix').' '.$subject)
            ->line(__('Superior University, SE Department. This is an automated email, please do not reply. For any query, log in to the portal.'));
    }
}
