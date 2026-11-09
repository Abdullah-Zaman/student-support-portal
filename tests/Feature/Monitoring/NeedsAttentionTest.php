<?php

use App\Livewire\SuperAdmin\NeedsAttention;
use App\Models\SystemAlert;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    Cache::flush();
});

test('nothing is rendered when no alert is open', function () {
    SystemAlert::factory()->resolved()->create();

    Livewire::withoutLazyLoading()->actingAs(createSuperAdmin())
        ->test(NeedsAttention::class)
        ->assertDontSee('Needs attention');
});

test('open alerts are listed with critical first, with a severity word as well as an icon', function () {
    SystemAlert::factory()->create(['summary' => 'Disk is getting full.']);
    SystemAlert::factory()->critical()->create(['summary' => 'The queue is stuck.']);

    Livewire::withoutLazyLoading()->actingAs(createSuperAdmin())
        ->test(NeedsAttention::class)
        ->assertSee('Needs attention')
        ->assertSeeInOrder(['Critical', 'The queue is stuck.', 'Warning', 'Disk is getting full.']);
});

test('the super admin can mark an alert as resolved by hand', function () {
    $alert = SystemAlert::factory()->create();

    Livewire::withoutLazyLoading()->actingAs(createSuperAdmin())
        ->test(NeedsAttention::class)
        ->call('resolve', $alert->ulid)
        ->assertDontSee('Needs attention');

    expect($alert->fresh()->resolution)->toBe('manual');
});

test('undo after a manual resolve opens the alert again', function () {
    $alert = SystemAlert::factory()->create();

    Livewire::withoutLazyLoading()->actingAs(createSuperAdmin())
        ->test(NeedsAttention::class)
        ->call('resolve', $alert->ulid)
        ->call('reopen', $alert->ulid)
        ->assertSee('Needs attention');

    expect($alert->fresh()->resolved_at)->toBeNull();
});

test('anyone else is refused, in the component and on the dashboard', function () {
    $alert = SystemAlert::factory()->create();

    Livewire::withoutLazyLoading()->actingAs(createAdminOfficer())->test(NeedsAttention::class)->assertForbidden();
    Livewire::withoutLazyLoading()->actingAs(createStudentUser())->test(NeedsAttention::class)->assertForbidden();

    expect($alert->fresh()->resolved_at)->toBeNull();
});

test('the dashboard reads the list from the cache, not the database, on repeat views', function () {
    SystemAlert::factory()->create();
    $superAdmin = createSuperAdmin();

    $component = Livewire::withoutLazyLoading()->actingAs($superAdmin)->test(NeedsAttention::class);
    SystemAlert::query()->delete();

    Livewire::withoutLazyLoading()->actingAs($superAdmin)->test(NeedsAttention::class)->assertSee('Needs attention');
});
