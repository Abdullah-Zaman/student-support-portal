<?php

namespace App\Listeners;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Support\Monitoring\Alerts;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;
use Spatie\Backup\Events\CleanupHasFailed;
use Spatie\Backup\Events\HealthyBackupWasFound;
use Spatie\Backup\Events\UnhealthyBackupWasFound;

/**
 * Turns the backup package's events into System health alerts. A failed or
 * unhealthy backup is critical. Only the exception class is recorded, never
 * its message, which could contain connection details.
 */
class RecordBackupAlert
{
    public function handle(BackupHasFailed|BackupWasSuccessful|CleanupHasFailed|UnhealthyBackupWasFound|HealthyBackupWasFound $event): void
    {
        match (true) {
            $event instanceof BackupHasFailed => Alerts::raise(
                AlertType::Backup,
                AlertSeverity::Critical,
                'run',
                'The backup failed ('.class_basename($event->exception).'). The newest off-site backup may be out of date.',
            ),
            $event instanceof CleanupHasFailed => Alerts::raise(
                AlertType::Backup,
                AlertSeverity::Critical,
                'cleanup',
                'Cleaning old backups failed ('.class_basename($event->exception).').',
            ),
            $event instanceof UnhealthyBackupWasFound => Alerts::raise(
                AlertType::Backup,
                AlertSeverity::Critical,
                'health',
                'The backup check found the off-site backups unhealthy: no recent backup was found.',
                accumulate: false,
            ),
            $event instanceof BackupWasSuccessful => Alerts::clear(AlertType::Backup, 'run'),
            default => Alerts::clear(AlertType::Backup, 'health'),
        };
    }
}
