<?php

namespace App\Console\Commands;

use App\Support\Monitoring\AlertMailer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('monitoring:notify {--summary : Send the daily summary instead of the due alerts}')]
#[Description('Email the Super Admin the alerts that are due, or the daily summary')]
class MonitoringNotify extends Command
{
    public function handle(): int
    {
        if ($this->option('summary')) {
            $this->components->info(AlertMailer::sendDailySummary() ? 'Daily summary sent.' : 'Nothing to summarise.');

            return self::SUCCESS;
        }

        $sent = AlertMailer::sendDue();

        $this->components->info("Emailed {$sent} alert(s).");

        return self::SUCCESS;
    }
}
