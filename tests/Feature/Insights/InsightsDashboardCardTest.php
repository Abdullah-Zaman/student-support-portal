<?php

use App\Enums\ApplicationStatus;
use App\Enums\RoleName;
use App\Models\Department;
use App\Models\Faculty;
use App\Support\Insights;

beforeEach(function () {
    createRoles();
});

test('the dashboard card is hidden while the switch is off and shown when it is on', function (string $role) {
    $department = Department::factory()->create();
    $user = match ($role) {
        'admin' => createAdminOfficer($department),
        'hod' => createHod($department),
        'dean' => createDean(),
    };
    $roleName = $role === 'admin' ? RoleName::AdminOfficer : RoleName::from($role);

    $this->actingAs($user)->get(route($role.'.dashboard'))->assertOk()->assertDontSee('Insights this semester');

    Insights::setEnabledForRole($roleName, true);

    $this->actingAs($user)->get(route($role.'.dashboard'))
        ->assertOk()
        ->assertSee('Insights this semester')
        ->assertSee('View insights')
        ->assertSee(route($role.'.insights'));

    Insights::setEnabledForRole($roleName, false);

    $this->actingAs($user)->get(route($role.'.dashboard'))->assertDontSee('Insights this semester');
})->with(['admin', 'hod', 'dean']);

test('the card shows pending with staff, average resolution and this week for the own department only', function () {
    $mine = Department::factory()->create();
    $other = Department::factory()->create();
    Insights::setEnabledForRole(RoleName::AdminOfficer, true);

    createApplicationInDepartment($mine, createStudentUser($mine));
    createApplicationInDepartment($mine, createStudentUser($mine))->forceFill(['status' => ApplicationStatus::InfoRequired])->save();
    createApplicationInDepartment($other, createStudentUser($other));
    createApplicationInDepartment($other, createStudentUser($other));

    $this->actingAs(createAdminOfficer($mine))->get(route('admin.dashboard'))
        ->assertSeeHtml('data-test="insights-card-pending">1<')
        ->assertSeeHtml('data-test="insights-card-week">2<');
});

test('the dean card counts the whole faculty', function () {
    $faculty = Faculty::factory()->create();
    Insights::setEnabledForRole(RoleName::Dean, true);

    foreach (Department::factory()->count(2)->create(['faculty_id' => $faculty->id]) as $department) {
        createApplicationInDepartment($department, createStudentUser($department));
    }

    $this->actingAs(createDean($faculty))->get(route('dean.dashboard'))
        ->assertSeeHtml('data-test="insights-card-pending">2<');
});
