<?php

namespace App\Jobs;

use App\Actions\Google\SyncGmailReplies;
use App\Models\GoogleAccount;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Imports the replies of one connected staff Gmail. One job per account at
 * a time, so a slow sync is never started twice.
 */
class SyncGmailRepliesForAccount implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public int $uniqueFor = 600;

    public function __construct(public GoogleAccount $account) {}

    public function uniqueId(): string
    {
        return (string) $this->account->id;
    }

    public function handle(SyncGmailReplies $sync): void
    {
        $sync->handle($this->account->refresh());
    }
}
