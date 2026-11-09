<?php

namespace App\Support\Gmail;

use Illuminate\Http\Client\ConnectionException;

/**
 * Gmail calls for an account are paused after repeated failures. It is a
 * ConnectionException so every caller that already retries temporary
 * Gmail trouble treats it the same way.
 */
class GmailTemporarilyUnavailable extends ConnectionException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct(__('Gmail is temporarily unavailable, try again shortly'));
    }
}
