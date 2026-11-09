<?php

namespace App\Console\Commands;

use App\Support\Monitoring\Checks;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('monitoring:check')]
#[Description('Run the cheap early-warning checks and raise or resolve alerts')]
class MonitoringCheck extends Command
{
    public function handle(): int
    {
        $names = Checks::runAll();

        $this->components->info('Ran '.count($names).' checks: '.implode(', ', $names).'.');

        return self::SUCCESS;
    }
}
