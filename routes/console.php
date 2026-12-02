<?php

use App\Support\Monitoring\OffsiteBackup;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('gmail:sync-replies')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('insights:rebuild')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('email-log:hide-old')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('monitoring:housekeeping')->hourly()->withoutOverlapping();
Schedule::command('monitoring:heartbeat')->everyMinute();
Schedule::command('monitoring:check')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('monitoring:notify')->everyMinute()->withoutOverlapping();
Schedule::command('monitoring:notify --summary')->dailyAt((string) config('monitoring.email.summary_time', '20:00'))->timezone('Asia/Karachi')->withoutOverlapping();

Schedule::command('backup:run')->dailyAt('02:00')->timezone('Asia/Karachi')->withoutOverlapping()
    ->when(fn () => OffsiteBackup::isConfigured())
    ->onSuccess(fn () => Artisan::call('backup:clean'))
    ->after(fn () => Artisan::call('backup:monitor'));
Schedule::call(fn () => OffsiteBackup::reportIfNotConfigured())->name('backup-config-check')->dailyAt('02:00')->timezone('Asia/Karachi');
