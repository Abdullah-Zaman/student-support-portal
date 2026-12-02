<?php

namespace App\Console\Commands;

use App\Models\EmailLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Hides email log rows older than the retention period from Admin Officers.
 * Nothing is deleted: the Super Admin still sees every row. Runs daily.
 */
#[Signature('email-log:hide-old {--days=90 : Hide rows older than this many days}')]
#[Description('Hide email log rows older than 90 days from Admin Officers')]
class HideOldEmailLogs extends Command
{
    public function handle(): int
    {
        $hidden = EmailLog::query()
            ->whereNull('hidden_at')
            ->where('created_at', '<', now()->subDays((int) $this->option('days')))
            ->update(['hidden_at' => now()]);

        $this->info("Hid {$hidden} old email log rows.");

        return self::SUCCESS;
    }
}
