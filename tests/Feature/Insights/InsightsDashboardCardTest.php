<?php

use App\Enums\ApplicationStatus;
use App\Enums\RoleName;
use App\Livewire\Insights\Card;
use App\Models\Department;
use App\Models\Faculty;
use App\Support\Insights;
use Livewire\Livewire;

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
        ->assertSee('Insights this semester');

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

    $admin = createAdminOfficer($mine);

    $this->actingAs($admin)->get(route('admin.dashboard'))
        ->assertSee('Insights this semester');

    Livewire::withoutLazyLoading()->actingAs($admin)->test(Card::class)
        ->assertSeeHtml('data-test="insights-card-pending">1<')
        ->assertSeeHtml('data-test="insights-card-week">2<')
        ->assertSee('Last updated');
});

test('the dean card counts the whole faculty', function () {
    $faculty = Faculty::factory()->create();
    Insights::setEnabledForRole(RoleName::Dean, true);

    foreach (Department::factory()->count(2)->create(['faculty_id' => $faculty->id]) as $department) {
        createApplicationInDepartment($department, createStudentUser($department));
    }

    Livewire::withoutLazyLoading()->actingAs(createDean($faculty))->test(Card::class)
        ->assertSeeHtml('data-test="insights-card-pending">2<');
});
