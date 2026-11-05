<?php

namespace App\Support\Mail;

use Carbon\CarbonInterface;
use RuntimeException;

/**
 * No sender account can send a student email right now. The email is not
 * lost: it is retried at the given time, and the Admin is alerted.
 */
class NoStudentMailSender extends RuntimeException
{
    public function __construct(public readonly bool $limitReached, public readonly CarbonInterface $retryAt)
    {
        parent::__construct($limitReached
            ? __('Every active sender account has reached its daily limit.')
            : __('No active sender account is connected for student emails.'));
    }
}
