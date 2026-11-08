<?php

use App\Enums\RoleName;
use App\Livewire\SuperAdmin\Settings\Edit;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use App\Support\Insights;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

test('insights are off for every role by default', function () {
    $department = Department::factory()->create();

    foreach ([createAdminOfficer($department), createHod($department), createDean()] as $user) {
        expect(Gate::forUser($user)->allows('view-insights'))->toBeFalse();
    }
});

test('the super admin switches turn insights on and off for each role at once', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $hod = createHod($department);
    $dean = createDean(Faculty::factory()->create());

    Livewire::actingAs(createSuperAdmin())
        ->test(Edit::class)
        ->assertSet('insights_admin_officer', false)
        ->set('insights_admin_officer', true)
        ->set('insights_dean', true)
        ->call('save')
        ->assertHasNoErrors();

    expect(Gate::forUser($admin)->allows('view-insights'))->toBeTrue()
        ->and(Gate::forUser($hod)->allows('view-insights'))->toBeFalse()
        ->and(Gate::forUser($dean)->allows('view-insights'))->toBeTrue();

    Livewire::actingAs(createSuperAdmin())
        ->test(Edit::class)
        ->set('insights_admin_officer', false)
        ->call('save');

    expect(Gate::forUser($admin->fresh())->allows('view-insights'))->toBeFalse();
});

test('students and the super admin never pass the insights gate', function () {
    Insights::setEnabledForRole(RoleName::AdminOfficer, true);
    Insights::setEnabledForRole(RoleName::Hod, true);
    Insights::setEnabledForRole(RoleName::Dean, true);

    expect(Gate::forUser(createStudentUser())->allows('view-insights'))->toBeFalse()
        ->and(Gate::forUser(createSuperAdmin())->allows('view-insights'))->toBeFalse();
});

test('a staff member without a department or faculty has no insights', function () {
    Insights::setEnabledForRole(RoleName::Hod, true);

    $hod = User::factory()->create(['department_id' => null]);
    $hod->assignRole(RoleName::Hod->value);

    expect(Gate::forUser($hod)->allows('view-insights'))->toBeFalse();
});
