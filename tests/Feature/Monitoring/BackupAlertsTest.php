<?php

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\SystemAlert;
use App\Support\Monitoring\OffsiteBackup;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;
use Spatie\Backup\Events\UnhealthyBackupWasFound;

test('a failed backup is a critical alert without the exception message', function () {
    Event::dispatch(new BackupHasFailed(new RuntimeException('key=SECRETKEY123456789012345'), 'backup_offsite', 'app'));

    $alert = SystemAlert::sole();

    expect($alert->type)->toBe(AlertType::Backup)
        ->and($alert->severity)->toBe(AlertSeverity::Critical)
        ->and($alert->summary)->toContain('RuntimeException')->not->toContain('SECRET');
});

test('an unhealthy backup is critical and a successful backup resolves the failure', function () {
    Event::dispatch(new UnhealthyBackupWasFound('backup_offsite', 'app', collect()));
    Event::dispatch(new BackupHasFailed(new RuntimeException('x')));

    expect(SystemAlert::whereNull('resolved_at')->count())->toBe(2);

    Event::dispatch(new BackupWasSuccessful('backup_offsite', 'app'));

    expect(SystemAlert::whereNull('resolved_at')->count())->toBe(1)
        ->and(SystemAlert::whereNull('resolved_at')->sole()->severity)->toBe(AlertSeverity::Critical);
});

test('the daily backup is scheduled at 02:00 Karachi time and backs up the database and all uploads off-site', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'backup:run'));

    expect($event->expression)->toBe('0 2 * * *')
        ->and($event->timezone)->toBe('Asia/Karachi')
        ->and(config('backup.backup.destination.disks'))->toBe(['backup_offsite'])
        ->and(config('backup.backup.source.files.include'))->toBe([storage_path('app')])
        ->and(config('backup.cleanup.default_strategy.keep_weekly_backups_for_weeks'))->toBe(4)
        ->and(config('backup.cleanup.default_strategy.keep_monthly_backups_for_months'))->toBe(3)
        ->and(config('backup.backup.password'))->toBe(env('BACKUP_ARCHIVE_PASSWORD'));
});

test('backup tasks are skipped with one warning while the off-site settings are missing', function () {
    config(['filesystems.disks.backup_offsite.key' => null, 'backup.backup.password' => null]);

    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'backup:run'));
    OffsiteBackup::reportIfNotConfigured();
    OffsiteBackup::reportIfNotConfigured();

    $alert = SystemAlert::sole();

    expect($event->filtersPass(app()))->toBeFalse()
        ->and($alert->severity)->toBe(AlertSeverity::Warning)
        ->and($alert->summary)->toContain('BACKUP_S3');

    config([
        'filesystems.disks.backup_offsite' => ['key' => 'k', 'secret' => 's', 'region' => 'r', 'bucket' => 'b'],
        'backup.backup.password' => 'p',
    ]);
    OffsiteBackup::reportIfNotConfigured();

    expect($event->filtersPass(app()))->toBeTrue()
        ->and(SystemAlert::whereNull('resolved_at')->count())->toBe(0);
});
