<?php

namespace App\Support\Mail;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Records that an email could not be sent, without letting the failure
 * reach the user. Callers catch the exception and hand it here, so a
 * misconfigured or unreachable mail server never turns a registration,
 * password reset or scheduled job into a 500.
 *
 * The same context is logged at most once an hour, so a mail server that
 * stays down does not flood the log from jobs that retry every minute.
 * Only the exception class and message are logged, never the email.
 */
class MailFailure
{
    public const LOG_COOLDOWN_MINUTES = 60;

    public static function report(string $context, Throwable $exception): void
    {
        try {
            if (! Cache::add('mail-failure-logged:'.md5($context), true, now()->addMinutes(self::LOG_COOLDOWN_MINUTES))) {
                return;
            }

            Log::warning("Email could not be sent ({$context}).", [
                'exception' => $exception::class,
                'error' => self::safeMessage($exception),
            ]);
        } catch (Throwable) {
            // Reporting a mail failure must never fail the caller.
        }
    }

    /**
     * A database error's message holds the full SQL with its bindings,
     * which for a queued email includes the job payload (a reset token, an
     * address), so only its SQLSTATE is kept. Other messages, such as the
     * SMTP server's reply, are kept but shortened.
     */
    private static function safeMessage(Throwable $exception): string
    {
        if ($exception instanceof QueryException) {
            return 'Database error, SQLSTATE '.$exception->getCode();
        }

        return Str::limit($exception->getMessage(), 300);
    }
}
