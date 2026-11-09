<?php

namespace App\Console\Commands;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Support\ApplicationStatsRollup;
use App\Support\Monitoring\Alerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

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
        try {
            $fixed = ApplicationStatsRollup::rebuild();
        } catch (Throwable $exception) {
            Alerts::raise(AlertType::InsightsRebuild, AlertSeverity::Warning, 'failed', 'The nightly Insights rebuild failed.');

            throw $exception;
        }

        if ($fixed > 0) {
            Alerts::raise(AlertType::InsightsRebuild, AlertSeverity::Warning, 'fixed', "The nightly Insights rebuild fixed {$fixed} differing row(s).");
        } else {
            Alerts::clearType(AlertType::InsightsRebuild);
        }

        $this->components->info($fixed === 0 ? 'The Insights counters already match the applications.' : "Fixed {$fixed} differing row(s).");

        return self::SUCCESS;
    }
}
