<?php

namespace App\Console\Commands;

use App\Support\Monitoring\Alerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('monitoring:housekeeping')]
#[Description('Resolve quiet event alerts and delete old resolved alerts')]
class MonitoringHousekeeping extends Command
{
    public function handle(): int
    {
        Alerts::clearQuietEvents();
        $deleted = Alerts::deleteOldResolved();

        $this->components->info("Deleted {$deleted} old resolved alert(s).");

        return self::SUCCESS;
    }
}
