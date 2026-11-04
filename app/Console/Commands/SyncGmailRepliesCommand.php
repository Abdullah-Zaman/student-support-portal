<?php

namespace App\Console\Commands;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Jobs\SyncGmailRepliesForAccount;
use App\Models\GoogleAccount;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('gmail:sync-replies')]
#[Description('Queue a reply import for every connected Admin Officer, HOD and Dean Gmail that allows reading replies')]
class SyncGmailRepliesCommand extends Command
{
    public function handle(): int
    {
        $queued = GoogleAccount::query()
            ->where('needs_reconnect', false)
            ->where('scopes', 'like', '%'.GoogleAccount::GMAIL_READONLY_SCOPE.'%')
            ->whereHas('user', fn ($user) => $user
                ->where('status', UserStatus::Active)
                ->role([RoleName::AdminOfficer->value, RoleName::Hod->value, RoleName::Dean->value]))
            ->get()
            ->each(fn (GoogleAccount $account) => SyncGmailRepliesForAccount::dispatch($account))
            ->count();

        $this->info("Queued {$queued} Gmail reply sync(s).");

        return self::SUCCESS;
    }
}
