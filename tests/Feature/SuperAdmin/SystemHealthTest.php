<?php

use App\Enums\AlertType;
use App\Livewire\SuperAdmin\SystemHealth;
use App\Models\Department;
use App\Models\SupportRequest;
use App\Models\SupportRequestMessage;
use App\Models\SystemAlert;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

test('only the Super Admin can open System health', function () {
    $department = Department::factory()->create();

    $this->actingAs(createAdminOfficer($department))->get(route('super-admin.system-health'))->assertForbidden();
    $this->actingAs(createHod($department))->get(route('super-admin.system-health'))->assertForbidden();
    $this->actingAs(createSuperAdmin())->get(route('super-admin.system-health'))->assertOk();
});

test('the tabs and the severity and type filters narrow the list and an alert can be resolved', function () {
    SystemAlert::factory()->critical()->create(['summary' => 'Critical server error']);
    SystemAlert::factory()->create(['type' => AlertType::FailedLogins, 'summary' => 'Many failed logins']);
    SystemAlert::factory()->resolved()->create(['summary' => 'Old resolved one']);

    $component = Livewire::actingAs(createSuperAdmin())->test(SystemHealth::class)
        ->assertSee('Critical server error')->assertSee('Many failed logins')->assertDontSee('Old resolved one')
        ->set('severity', 'critical')->assertSee('Critical server error')->assertDontSee('Many failed logins')
        ->set('severity', '')->set('group', 'security')->assertSee('Many failed logins')->assertDontSee('Critical server error')
        ->set('group', '')->set('tab', 'resolved')->assertSee('Old resolved one')->assertDontSee('Critical server error')
        ->set('tab', 'open');

    $component->call('resolve', SystemAlert::query()->where('summary', 'Many failed logins')->value('ulid'))->assertDontSee('Many failed logins');

    expect(SystemAlert::query()->where('summary', 'Many failed logins')->value('resolved_at'))->not->toBeNull();
});

test('a non Super Admin cannot resolve an alert', function () {
    $alert = SystemAlert::factory()->create();

    Livewire::actingAs(createAdminOfficer(Department::factory()->create()))->test(SystemHealth::class)->assertForbidden();
    expect($alert->refresh()->resolved_at)->toBeNull();
});

test('the sidebar shows a red count of open critical alerts and the dashboard links to the page', function () {
    $superAdmin = createSuperAdmin();
    SystemAlert::factory()->critical()->count(2)->create();
    SystemAlert::factory()->critical()->resolved()->create();
    SystemAlert::factory()->create();

    $this->actingAs($superAdmin)->get(route('super-admin.dashboard'))
        ->assertSeeHtml('data-test="sidebar-system-health"')
        ->assertSeeHtml('data-test="critical-alert-count"');

    SystemAlert::query()->delete();
    $this->actingAs($superAdmin)->get(route('super-admin.dashboard'))->assertDontSeeHtml('data-test="critical-alert-count"');
});

test('the menu search shows for the Super Admin and Admin Officer only', function () {
    $department = Department::factory()->create();

    $this->actingAs(createSuperAdmin())->get(route('super-admin.dashboard'))->assertSeeHtml('data-test="nav-search"');
    $this->actingAs(createAdminOfficer($department))->get(route('admin.dashboard'))->assertSeeHtml('data-test="nav-search"');
    $this->actingAs(createHod($department))->get(route('hod.dashboard'))->assertDontSeeHtml('data-test="nav-search"');
    $this->actingAs(createDean($department->faculty))->get(route('dean.dashboard'))->assertDontSeeHtml('data-test="nav-search"');
});

test('the Super Admin support badge counts unread messages only', function () {
    $superAdmin = createSuperAdmin();
    $request = SupportRequest::factory()->create();

    $this->actingAs($superAdmin)->get(route('super-admin.dashboard'))->assertDontSeeHtml('data-sidebar-count');

    SupportRequestMessage::factory()->create(['support_request_id' => $request->id, 'sender_id' => $request->reporter_id]);
    $this->actingAs($superAdmin)->get(route('super-admin.dashboard'))->assertSeeHtml('data-sidebar-count');
});

test('resolved alerts show how they were resolved and how often they reopened', function () {
    $admin = createSuperAdmin();
    $admin->forceFill(['name' => 'Sana Khan'])->save();

    SystemAlert::factory()->create(['summary' => 'Quiet event', 'resolved_at' => now(), 'resolution' => 'quiet']);
    SystemAlert::factory()->create(['summary' => 'By hand', 'resolved_at' => now(), 'resolution' => 'manual', 'resolved_by' => $admin->id, 'reopened_count' => 2]);
    SystemAlert::factory()->create(['summary' => 'Back again', 'reopened_count' => 1, 'reopened_at' => now()]);

    Livewire::actingAs($admin)->test(SystemHealth::class)
        ->assertSee('Reopened')->assertSee('Back again')
        ->set('tab', 'resolved')
        ->assertSee('Resolved automatically, not seen for 24 hours')
        ->assertSee('Resolved manually by Sana Khan')
        ->assertSee('Reopened 2 times');
});

test('housekeeping labels quiet event alerts differently from condition alerts', function () {
    $event = SystemAlert::factory()->create(['type' => AlertType::CspViolation, 'last_seen_at' => now()->subHours(30)]);
    $condition = SystemAlert::factory()->create(['type' => AlertType::Backup, 'last_seen_at' => now()->subHours(30)]);

    $this->artisan('monitoring:housekeeping')->assertSuccessful();

    expect($event->fresh()->resolution)->toBe('quiet')->and($condition->fresh()->resolution)->toBe('auto');
});
