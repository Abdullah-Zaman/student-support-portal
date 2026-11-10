<?php

namespace App\Support\Monitoring;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;

/**
 * Knows whether the off-site backup disk and the archive password are set.
 * Without them every backup task would throw, so the schedule skips the
 * tasks and raises one clear warning instead.
 */
class OffsiteBackup
{
    /**
     * @var list<string>
     */
    private const REQUIRED_SETTINGS = [
        'filesystems.disks.backup_offsite.key',
        'filesystems.disks.backup_offsite.secret',
        'filesystems.disks.backup_offsite.region',
        'filesystems.disks.backup_offsite.bucket',
        'backup.backup.password',
    ];

    public static function isConfigured(): bool
    {
        foreach (self::REQUIRED_SETTINGS as $setting) {
            if (blank(config($setting))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Raises one warning while the settings are missing, and clears it once they are set.
     */
    public static function reportIfNotConfigured(): void
    {
        if (self::isConfigured()) {
            Alerts::clear(AlertType::Backup, 'not-configured');

            return;
        }

        Alerts::raise(
            AlertType::Backup,
            AlertSeverity::Warning,
            'not-configured',
            'Backups are skipped because the off-site storage (BACKUP_S3_* settings) or BACKUP_ARCHIVE_PASSWORD is not set in .env.',
            accumulate: false,
        );
    }
}
