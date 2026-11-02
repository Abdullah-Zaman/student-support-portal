<?php

namespace App\Support\Mail;

/**
 * Outside production the portal must not email real people unless
 * MAIL_ALWAYS_TO redirects every message to a safe inbox. This answers
 * whether mail may go out right now.
 */
class MailSafetyGuard
{
    public static function blockedReason(): ?string
    {
        if (app()->isProduction() || ! config('mail.require_always_to')) {
            return null;
        }

        if (filled(config('mail.always_to'))) {
            return null;
        }

        return __('Email was not sent: MAIL_ALWAYS_TO is empty and this is not a production environment.');
    }
}
