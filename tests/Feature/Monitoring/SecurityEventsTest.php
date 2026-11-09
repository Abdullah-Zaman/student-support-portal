<?php

use App\Enums\AlertType;
use App\Models\SystemAlert;
use App\Support\Monitoring\SecurityEvents;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
    createRoles();
});

test('failed logins raise an alert only once the threshold is reached and never store the address', function () {
    config(['monitoring.security.failed_logins.count' => 3]);

    SecurityEvents::failedLogin('203.0.113.9');
    SecurityEvents::failedLogin('203.0.113.9');

    expect(SystemAlert::count())->toBe(0);

    SecurityEvents::failedLogin('203.0.113.9');

    $alert = SystemAlert::sole();

    expect($alert->type)->toBe(AlertType::FailedLogins)
        ->and($alert->summary)->not->toContain('203.0.113.9')
        ->and($alert->fingerprint)->not->toContain('203');
});

test('real failed login attempts through the login form are counted', function () {
    config(['monitoring.security.failed_logins.count' => 2]);
    $student = createStudentUser();

    foreach (range(1, 2) as $ignored) {
        $this->post(route('login.store'), ['email' => $student->email, 'password' => 'wrong-password']);
    }

    expect(SystemAlert::where('type', AlertType::FailedLogins->value)->exists())->toBeTrue();
});

test('repeated 403 responses for one user raise an alert', function () {
    config(['monitoring.security.forbidden.count' => 2]);
    $student = createStudentUser();

    $this->actingAs($student)->get(route('super-admin.dashboard'))->assertForbidden();
    $this->actingAs($student)->get(route('super-admin.dashboard'))->assertForbidden();

    expect(SystemAlert::where('type', AlertType::RepeatedForbidden->value)->exists())->toBeTrue();
});

test('rate limit hits raise an alert at the threshold', function () {
    config(['monitoring.security.rate_limited.count' => 2]);

    SecurityEvents::rateLimited('198.51.100.4');
    SecurityEvents::rateLimited('198.51.100.4');

    expect(SystemAlert::where('type', AlertType::RateLimited->value)->exists())->toBeTrue();
});
