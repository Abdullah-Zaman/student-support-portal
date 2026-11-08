<?php

use App\Enums\ApplicationStatus;
use App\Enums\ForwardTarget;
use App\Enums\RoleName;
use App\Livewire\Insights\Index;
use App\Models\Department;
use App\Models\Faculty;
use App\Support\Insights;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

test('the insights page is a 403 for every staff role while its switch is off', function (string $role) {
    $department = Department::factory()->create();
    $user = match ($role) {
        'admin' => createAdminOfficer($department),
        'hod' => createHod($department),
        'dean' => createDean(),
    };
    $route = ($role === 'admin' ? 'admin' : $role).'.insights';

    $this->actingAs($user)->get(route($route))->assertForbidden();
})->with(['admin', 'hod', 'dean']);

test('the insights page opens once the switch for the role is on', function (string $role) {
    $department = Department::factory()->create();
    $user = match ($role) {
        'admin' => createAdminOfficer($department),
        'hod' => createHod($department),
        'dean' => createDean(),
    };
    $roleName = $role === 'admin' ? RoleName::AdminOfficer : RoleName::from($role);
    Insights::setEnabledForRole($roleName, true);

    $this->actingAs($user)->get(route(($role === 'admin' ? 'admin' : $role).'.insights'))
        ->assertOk()
        ->assertSee('counts only, no student details');
})->with(['admin', 'hod', 'dean']);

test('one role switch does not open the page for another role', function () {
    $department = Department::factory()->create();
    Insights::setEnabledForRole(RoleName::Hod, true);

    $this->actingAs(createAdminOfficer($department))->get(route('admin.insights'))->assertForbidden();
});

test('students and the super admin cannot open an insights page', function () {
    foreach (RoleName::cases() as $role) {
        Insights::setEnabledForRole($role, true);
    }
    $department = Department::factory()->create();

    $this->actingAs(createStudentUser($department))->get(route('admin.insights'))->assertForbidden();
    $this->actingAs(createSuperAdmin())->get(route('admin.insights'))->assertForbidden();
});

test('the sidebar shows Insights only when it is switched on for the role', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertDontSee('data-test="sidebar-insights"', false);

    Insights::setEnabledForRole(RoleName::AdminOfficer, true);

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee('data-test="sidebar-insights"', false);

    Insights::setEnabledForRole(RoleName::AdminOfficer, false);

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertDontSee('data-test="sidebar-insights"', false);
});

test('switching the role off blocks an already open page on its next action', function () {
    $department = Department::factory()->create();
    $hod = createHod($department);
    Insights::setEnabledForRole(RoleName::Hod, true);

    $component = Livewire::actingAs($hod)->test(Index::class)->assertOk();

    Insights::setEnabledForRole(RoleName::Hod, false);

    $component->call('setRange', '30')->assertForbidden();
});

test('an admin officer sees only their own department and the range pills work', function () {
    $mine = Department::factory()->create(['name' => 'Software Engineering']);
    $other = Department::factory()->create();
    Insights::setEnabledForRole(RoleName::AdminOfficer, true);

    createApplicationInDepartment($mine, createStudentUser($mine));
    createApplicationInDepartment($other, createStudentUser($other))->forceFill(['status' => ApplicationStatus::InProgress])->save();
    createApplicationInDepartment($other, createStudentUser($other));

    Livewire::actingAs(createAdminOfficer($mine))
        ->test(Index::class)
        ->assertSet('range', 'semester')
        ->assertSee('Software Engineering')
        ->assertSeeHtml('data-test="kpi-submitted">1<')
        ->call('setRange', 'all')
        ->assertSet('range', 'all')
        ->call('setRange', 'bogus')
        ->assertSet('range', 'semester');
});

test('the page shows only counts and never a student name, email or registration number', function () {
    $department = Department::factory()->create();
    $student = createStudentUser($department);
    createApplicationForStudent($student);
    Insights::setEnabledForRole(RoleName::AdminOfficer, true);

    Livewire::actingAs(createAdminOfficer($department))
        ->test(Index::class)
        ->assertDontSee($student->name)
        ->assertDontSee($student->email)
        ->assertDontSee($student->student->registration_no);
});

test('a dean sees the department comparison with fastest and slowest tags and stacked stages', function () {
    $faculty = Faculty::factory()->create(['name' => 'Faculty of CS and IT']);
    $se = Department::factory()->create(['faculty_id' => $faculty->id, 'name' => 'Software Engineering']);
    $cs = Department::factory()->create(['faculty_id' => $faculty->id, 'name' => 'Computer Science']);
    Insights::setEnabledForRole(RoleName::Dean, true);

    foreach ([[$se, 1], [$cs, 6]] as [$department, $days]) {
        $application = createApplicationForStudent(createStudentUser($department));
        $application->forceFill([
            'status' => ApplicationStatus::Resolved,
            'created_at' => now()->subDays(10),
            'finished_at' => now()->subDays(10 - $days),
        ])->save();
        createApplicationForStudent(createStudentUser($department))->forceFill(['status' => ApplicationStatus::UnderReview, 'forwarded_to' => ForwardTarget::Dean])->save();
    }

    Livewire::actingAs(createDean($faculty))
        ->test(Index::class)
        ->assertSee('Faculty of CS and IT')
        ->assertSeeHtml('data-test="department-comparison"')
        ->assertSeeHtml('data-test="department-stages"')
        ->assertSee('Fastest')
        ->assertSee('Slowest')
        ->assertSeeInOrder(['Computer Science', 'Software Engineering']);
});

test('a hod and an admin officer do not get the department comparison', function () {
    $department = Department::factory()->create();
    Insights::setEnabledForRole(RoleName::Hod, true);

    Livewire::actingAs(createHod($department))
        ->test(Index::class)
        ->assertDontSeeHtml('data-test="department-comparison"')
        ->assertSee('Where pending applications sit');
});
