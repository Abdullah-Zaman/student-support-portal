<?php

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\StudentMailSender;
use App\Models\SupportRequest;
use App\Models\SystemAlert;
use App\Support\Monitoring\Checks;
use App\Support\Monitoring\ErrorCounter;
use App\Support\Monitoring\SlowPageSampler;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Cache::flush();
    createRoles();
});

function alertOf(AlertType $type): ?SystemAlert
{
    return SystemAlert::query()->where('type', $type->value)->first();
}

test('disk usage warns at 70 percent and is critical at 85 percent, then clears', function () {
    config(['monitoring.disk.warn_percent' => 0, 'monitoring.disk.critical_percent' => 101]);
    Checks::disk();

    expect(alertOf(AlertType::Disk)->severity)->toBe(AlertSeverity::Warning);

    config(['monitoring.disk.critical_percent' => 0]);
    Checks::disk();

    expect(alertOf(AlertType::Disk)->severity)->toBe(AlertSeverity::Critical);

    config(['monitoring.disk.warn_percent' => 101, 'monitoring.disk.critical_percent' => 101]);
    Checks::disk();

    expect(alertOf(AlertType::Disk)->resolved_at)->not->toBeNull();
});

test('the oldest waiting job raises a warning at 5 minutes and critical at 15', function () {
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(6)->getTimestamp(), 'created_at' => now()->getTimestamp()]);
    Checks::queueAge();

    expect(alertOf(AlertType::QueueAge)->severity)->toBe(AlertSeverity::Warning);

    DB::table('jobs')->update(['available_at' => now()->subMinutes(16)->getTimestamp()]);
    Checks::queueAge();

    expect(alertOf(AlertType::QueueAge)->severity)->toBe(AlertSeverity::Critical);

    DB::table('jobs')->delete();
    Checks::queueAge();

    expect(alertOf(AlertType::QueueAge)->resolved_at)->not->toBeNull();
});

test('sender quota warns at 80 percent on any account and is critical when all are at the limit', function () {
    StudentMailSender::factory()->create(['daily_limit' => 100])->forceFill(['sent_today' => 85, 'sent_on' => now()->toDateString()])->save();
    StudentMailSender::factory()->create(['daily_limit' => 100]);
    Checks::senderQuota();

    expect(alertOf(AlertType::SenderQuota)->severity)->toBe(AlertSeverity::Warning);

    StudentMailSender::query()->update(['sent_today' => 100, 'sent_on' => now()->toDateString()]);
    Checks::senderQuota();

    expect(alertOf(AlertType::SenderQuota)->severity)->toBe(AlertSeverity::Critical);
});

test('a student sender that needs reconnecting is critical and clears once fixed', function () {
    $sender = StudentMailSender::factory()->needsReconnect()->create();
    Checks::gmail();

    expect(alertOf(AlertType::GmailBroken)->severity)->toBe(AlertSeverity::Critical);

    $sender->update(['needs_reconnect' => false]);
    Checks::gmail();

    expect(alertOf(AlertType::GmailBroken)->resolved_at)->not->toBeNull();
});

test('open support requests are listed and clear when none are left', function () {
    SupportRequest::factory()->create();
    Checks::supportOpen();

    expect(alertOf(AlertType::SupportOpen))->not->toBeNull();

    SupportRequest::query()->update(['status' => 'resolved']);
    Checks::supportOpen();

    expect(alertOf(AlertType::SupportOpen)->resolved_at)->not->toBeNull();
});

test('the scheduler is late after 5 minutes, missed after 15 and clears on a heartbeat', function () {
    Cache::forever(Checks::HEARTBEAT_KEY, now()->subMinutes(6)->getTimestamp());
    Checks::scheduler();

    expect(alertOf(AlertType::Scheduler)->severity)->toBe(AlertSeverity::Warning);

    Cache::forever(Checks::HEARTBEAT_KEY, now()->subMinutes(16)->getTimestamp());
    Checks::scheduler();

    expect(alertOf(AlertType::Scheduler)->severity)->toBe(AlertSeverity::Critical);

    Checks::heartbeat();

    expect(alertOf(AlertType::Scheduler)->resolved_at)->not->toBeNull();
});

test('the heartbeat pings the configured URL and stays quiet when none is set', function () {
    Http::fake();

    Checks::heartbeat();
    Http::assertNothingSent();

    config(['monitoring.healthcheck_ping_url' => 'https://hc.example/ping']);
    Checks::heartbeat();
    Http::assertSent(fn ($request) => $request->url() === 'https://hc.example/ping');
});

test('slow pages use the 95th percentile of the sampled window', function () {
    foreach (range(1, 40) as $i) {
        SlowPageSampler::record($i <= 36 ? 200 : 1500);
    }

    Checks::slowPages();

    expect(alertOf(AlertType::SlowPages)->severity)->toBe(AlertSeverity::Warning);
});

test('the error rate warns at twice yesterday and clears otherwise', function () {
    Cache::put('monitoring:errors:'.now()->format('YmdH'), 10);
    Cache::put('monitoring:errors:'.now()->subDay()->format('YmdH'), 4);
    Checks::errorRate();

    expect(alertOf(AlertType::ErrorRate)->severity)->toBe(AlertSeverity::Warning);

    Cache::put('monitoring:errors:'.now()->subDay()->format('YmdH'), 9);
    Checks::errorRate();

    expect(alertOf(AlertType::ErrorRate)->resolved_at)->not->toBeNull()
        ->and(ErrorCounter::lastHours(1))->toBe(10);
});

test('the check command runs every check without failing', function () {
    $this->artisan('monitoring:check')->assertSuccessful();
});
