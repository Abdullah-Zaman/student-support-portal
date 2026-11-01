<?php

namespace App\Concerns;

/**
 * Retry queued notifications a few times with increasing delays so a
 * temporary failure (e.g. a network timeout) does not lose the mail.
 */
trait RetriesQueuedDelivery
{
    public int $tries = 3;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120, 600];
    }
}
