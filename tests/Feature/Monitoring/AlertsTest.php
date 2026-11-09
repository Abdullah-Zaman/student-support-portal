<?php

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\SystemAlert;
use App\Support\Monitoring\Alerts;

test('repeats of the same alert raise the count instead of adding rows', function () {
    Alerts::raise(AlertType::ServerError, AlertSeverity::Warning, 'a', 'first');
    Alerts::raise(AlertType::ServerError, AlertSeverity::Warning, 'a', 'second');
    Alerts::raise(AlertType::ServerError, AlertSeverity::Warning, 'b', 'other');

    expect(SystemAlert::count())->toBe(2)
        ->and(SystemAlert::where('summary', 'second')->first()->occurrences)->toBe(2);
});

test('a standing check does not inflate the count and a higher severity wins', function () {
    Alerts::raise(AlertType::Disk, AlertSeverity::Warning, '', 'Disk 72%', accumulate: false);
    Alerts::raise(AlertType::Disk, AlertSeverity::Critical, '', 'Disk 90%', accumulate: false);
    Alerts::raise(AlertType::Disk, AlertSeverity::Warning, '', 'Disk 71%', accumulate: false);

    $alert = SystemAlert::sole();

    expect($alert->occurrences)->toBe(1)->and($alert->severity)->toBe(AlertSeverity::Critical);
});

test('clearing resolves automatically and a recurrence reopens the alert', function () {
    Alerts::raise(AlertType::Disk, AlertSeverity::Warning, '', 'Disk 72%');
    Alerts::clear(AlertType::Disk);

    expect(SystemAlert::sole()->resolution)->toBe('auto');

    Alerts::raise(AlertType::Disk, AlertSeverity::Warning, '', 'Disk 73%');

    expect(SystemAlert::sole()->resolved_at)->toBeNull();
});

test('summaries are stripped of emails, tokens, long numbers and query strings', function () {
    $clean = Alerts::sanitize('Failed for ali@superior.edu.pk token=abcdef at /x?id=123456789 key AbCdEfGhIjKlMnOpQrStUvWxYz012 no 20261234567');

    expect($clean)->not->toContain('ali@')
        ->not->toContain('abcdef')
        ->not->toContain('123456789')
        ->not->toContain('AbCdEfGhIjKlMn')
        ->not->toContain('20261234567');
});

test('housekeeping resolves quiet events, keeps checked types and deletes old resolved rows', function () {
    $quiet = SystemAlert::factory()->create(['type' => AlertType::ServerError, 'last_seen_at' => now()->subHours(30)]);
    $checked = SystemAlert::factory()->create(['type' => AlertType::Disk, 'last_seen_at' => now()->subHours(30)]);
    $old = SystemAlert::factory()->resolved()->create(['resolved_at' => now()->subDays(40)]);

    $this->artisan('monitoring:housekeeping')->assertSuccessful();

    expect($quiet->fresh()->resolved_at)->not->toBeNull()
        ->and($checked->fresh()->resolved_at)->toBeNull()
        ->and(SystemAlert::find($old->id))->toBeNull();
});
