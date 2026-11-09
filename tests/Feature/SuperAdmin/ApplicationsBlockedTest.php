<?php

use App\Models\Department;
use App\Policies\ApplicationPolicy;

beforeEach(function () {
    createRoles();
});

test('the super admin gets a 403 on every application path', function () {
    $department = Department::factory()->create();
    $application = createApplicationInDepartment($department, createStudentUser($department));
    $superAdmin = createSuperAdmin();

    $this->actingAs($superAdmin)->get('/super-admin/applications')->assertForbidden();
    $this->actingAs($superAdmin)->get('/super-admin/applications/'.$application->id)->assertForbidden();
    $this->actingAs($superAdmin)->post('/super-admin/applications/'.$application->id)->assertForbidden();
});

test('the super admin policy denies applications', function () {
    $department = Department::factory()->create();
    $application = createApplicationInDepartment($department, createStudentUser($department));
    $superAdmin = createSuperAdmin();

    expect((new ApplicationPolicy)->viewAny($superAdmin))->toBeFalse()
        ->and((new ApplicationPolicy)->view($superAdmin, $application))->toBeFalse();
});

test('the super admin sidebar has no applications item and the tile is not a link', function () {
    $superAdmin = createSuperAdmin();

    $this->actingAs($superAdmin)->get(route('super-admin.dashboard'))
        ->assertOk()
        ->assertDontSee('/super-admin/applications');
});
