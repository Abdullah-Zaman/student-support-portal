<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function addFailedJob(string $failedAt): string
{
    $uuid = (string) Str::uuid();

    DB::table('failed_jobs')->insert([
        'uuid' => $uuid,
        'connection' => 'database',
        'queue' => 'default',
        'payload' => '{}',
        'exception' => 'RuntimeException',
        'failed_at' => $failedAt,
    ]);

    return $uuid;
}

test('failed jobs older than seven days are pruned every day', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event) => str_contains((string) $event->command, 'queue:prune-failed'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->command)->toEndWith(' queue:prune-failed --hours=168')
        ->and($events->first()->expression)->toBe('0 0 * * *');
});

test('the scheduled prune removes failed jobs older than seven days and keeps newer ones', function () {
    $this->travelTo('2026-11-26 00:00:00');
    $old = addFailedJob('2026-11-18 23:00:00');
    $recent = addFailedJob('2026-11-19 01:00:00');

    $this->artisan('queue:prune-failed --hours=168')->assertSuccessful();

    $this->assertDatabaseMissing('failed_jobs', ['uuid' => $old]);
    $this->assertDatabaseHas('failed_jobs', ['uuid' => $recent]);
});
