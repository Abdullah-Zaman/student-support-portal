<?php

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\SystemAlert;
use App\Notifications\SystemAlertEmail;
use App\Support\Monitoring\Alerts;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    createRoles();
    Notification::fake();
});

test('a critical alert is emailed at once and then at most once an hour', function () {
    $superAdmin = createSuperAdmin();
    $alert = SystemAlert::factory()->critical()->create(['type' => AlertType::QueueAge, 'summary' => 'The queue is stuck.']);

    $this->artisan('monitoring:notify')->assertSuccessful();
    Notification::assertSentToTimes($superAdmin, SystemAlertEmail::class, 1);

    $this->artisan('monitoring:notify');
    Notification::assertSentToTimes($superAdmin, SystemAlertEmail::class, 1);

    $alert->update(['last_emailed_at' => now()->subMinutes(61)]);
    $this->artisan('monitoring:notify');
    Notification::assertSentToTimes($superAdmin, SystemAlertEmail::class, 2);
});

test('a warning is emailed at most once a day', function () {
    $superAdmin = createSuperAdmin();
    $alert = SystemAlert::factory()->create(['type' => AlertType::Disk]);

    $this->artisan('monitoring:notify');
    $alert->update(['last_emailed_at' => now()->subHours(23)]);
    $this->artisan('monitoring:notify');

    Notification::assertSentToTimes($superAdmin, SystemAlertEmail::class, 1);

    $alert->update(['last_emailed_at' => now()->subHours(25)]);
    $this->artisan('monitoring:notify');

    Notification::assertSentToTimes($superAdmin, SystemAlertEmail::class, 2);
});

test('summary only alerts and resolved alerts are never emailed on their own', function () {
    $superAdmin = createSuperAdmin();
    SystemAlert::factory()->critical()->create(['type' => AlertType::CspViolation]);
    SystemAlert::factory()->create(['type' => AlertType::InsightsRebuild]);
    SystemAlert::factory()->critical()->resolved()->create(['type' => AlertType::Disk]);

    $this->artisan('monitoring:notify');

    Notification::assertNothingSent();
    expect($superAdmin)->not->toBeNull();
});

test('the 8 PM summary lists everything open, including summary only alerts', function () {
    $superAdmin = createSuperAdmin();
    SystemAlert::factory()->create(['type' => AlertType::CspViolation, 'summary' => 'Blocked script-src from evil.example on /login.']);
    SystemAlert::factory()->create(['type' => AlertType::InsightsRebuild, 'summary' => 'The nightly Insights rebuild fixed 3 differing row(s).']);

    $this->artisan('monitoring:notify --summary')->assertSuccessful();

    Notification::assertSentTo($superAdmin, SystemAlertEmail::class, fn (SystemAlertEmail $email) => $email->kind === 'summary' && count($email->alerts) === 2);
});

test('alerts go to the configured address instead of the Super Admins', function () {
    config(['monitoring.recipients_fallback' => 'ops@example.com']);
    $superAdmin = createSuperAdmin();
    SystemAlert::factory()->critical()->create(['type' => AlertType::QueueAge]);

    $this->artisan('monitoring:notify')->assertSuccessful();

    Notification::assertSentOnDemand(SystemAlertEmail::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'ops@example.com');
    Notification::assertNotSentTo($superAdmin, SystemAlertEmail::class);
});

test('the old Super Admin settings address redirects to the dashboard', function () {
    $this->actingAs(createSuperAdmin())->get('/super-admin/settings')->assertRedirect('/super-admin/dashboard');
});

test('no summary is sent when nothing is open or recently resolved', function () {
    createSuperAdmin();

    $this->artisan('monitoring:notify --summary')->assertSuccessful();

    Notification::assertNothingSent();
});

test('the email text carries only the label, the sanitized summary and a dashboard link', function () {
    $superAdmin = createSuperAdmin();
    SystemAlert::factory()->critical()->create(['type' => AlertType::ServerError, 'summary' => 'RuntimeException at Foo.php:10 on student.dashboard.']);

    Notification::fake();
    $this->artisan('monitoring:notify');

    Notification::assertSentTo($superAdmin, SystemAlertEmail::class, function (SystemAlertEmail $email) use ($superAdmin) {
        $text = collect($email->toMail($superAdmin)->introLines)->implode(' ');

        return str_contains($text, 'RuntimeException') && ! str_contains($text, '@');
    });
});

test('a resolved alert that happens again is reopened, counted and emailed at once even as a warning', function () {
    $superAdmin = createSuperAdmin();

    Alerts::raise(AlertType::ServerError, AlertSeverity::Warning, 'a', 'Broke');
    Alerts::clear(AlertType::ServerError, 'a');
    Notification::assertNothingSent();

    Alerts::raise(AlertType::ServerError, AlertSeverity::Warning, 'a', 'Broke again');

    $alert = SystemAlert::sole();

    expect($alert->resolved_at)->toBeNull()
        ->and($alert->reopened_count)->toBe(1)
        ->and($alert->isReopened())->toBeTrue();

    Notification::assertSentTo($superAdmin, SystemAlertEmail::class, fn (SystemAlertEmail $mail) => $mail->kind === 'regression');

    Alerts::raise(AlertType::ServerError, AlertSeverity::Warning, 'a', 'Broke a third time');
    Notification::assertSentToTimes($superAdmin, SystemAlertEmail::class, 1);
});

test('a manual undo is not counted as a regression', function () {
    $superAdmin = createSuperAdmin();
    $alert = SystemAlert::factory()->create();

    Alerts::resolveManually($alert);
    Alerts::reopenManually($alert);

    expect($alert->fresh()->reopened_count)->toBe(0);
    Notification::assertNothingSent();
});
