<?php

namespace App\Console\Commands;

use App\Support\Monitoring\Checks;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('monitoring:heartbeat')]
#[Description('Record that the scheduler is running and ping the external monitor if one is configured')]
class MonitoringHeartbeat extends Command
{
    public function handle(): int
    {
        Checks::heartbeat();

        return self::SUCCESS;
    }
}
