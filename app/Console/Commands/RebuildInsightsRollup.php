<?php

namespace App\Console\Commands;

use App\Support\ApplicationStatsRollup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Rebuilds the Insights daily counters from the real applications and
 * reports how many rows were wrong. Runs every night at 3 AM and can be
 * run by hand.
 */
#[Signature('insights:rebuild')]
#[Description('Rebuild the Insights daily counters from the real applications')]
class RebuildInsightsRollup extends Command
{
    public function handle(): int
    {
        $fixed = ApplicationStatsRollup::rebuild();

        $this->components->info($fixed === 0 ? 'The Insights counters already match the applications.' : "Fixed {$fixed} differing row(s).");

        return self::SUCCESS;
    }
}
