<?php

namespace App\Support\Gmail;

use RuntimeException;

/**
 * The email has more recipients than the confirm threshold and the
 * sender has not confirmed it yet. Nothing was sent.
 */
class MailboxSendNeedsConfirmation extends RuntimeException
{
    public function __construct(public readonly int $recipientCount)
    {
        parent::__construct(__('This email goes to :count recipients. Confirm to send it.', ['count' => $recipientCount]));
    }
}
