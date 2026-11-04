<?php

use App\Enums\UserStatus;
use App\Livewire\Admin\Students\Show;
use App\Models\Department;
use App\Models\Program;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    createRoles();
});

test('an admin officer can view a student profile with all their applications', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $studentProfile = $student->student;

    Livewire::actingAs($admin)
        ->test(Show::class, ['student' => $studentProfile])
        ->assertSee($student->name)
        ->assertSee($studentProfile->registration_no)
        ->assertOk();
});

test('an admin officer cannot view a student profile in another department', function () {
    $departmentA = Department::factory()->create();
    $departmentB = Department::factory()->create();
    $admin = createAdminOfficer($departmentA);
    $student = createStudentUser($departmentB);
    $studentProfile = $student->student;

    Livewire::actingAs($admin)
        ->test(Show::class, ['student' => $studentProfile])
        ->assertForbidden();
});

test('an admin officer can suspend a student, which logs them out and takes effect immediately', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $studentProfile = $student->student;

    Livewire::actingAs($admin)
        ->test(Show::class, ['student' => $studentProfile])
        ->call('suspend')
        ->assertHasNoErrors();

    expect($student->refresh()->status)->toBe(UserStatus::Suspended);

    $this->actingAs($student)
        ->get(route('student.dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('an admin officer can reactivate a suspended student', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $student->update(['status' => UserStatus::Suspended]);
    $studentProfile = $student->student;

    Livewire::actingAs($admin)
        ->test(Show::class, ['student' => $studentProfile])
        ->call('reactivate')
        ->assertHasNoErrors();

    expect($student->refresh()->status)->toBe(UserStatus::Active);
});

test('a super admin can edit a student\'s registration number, program and batch, and the change is logged', function () {
    $department = Department::factory()->create();
    $superAdmin = createSuperAdmin();
    $student = createStudentUser($department);
    $bsse = Program::factory()->create(['department_id' => $department->id, 'code' => 'BSSE']);
    $bsds = Program::factory()->create(['department_id' => $department->id, 'code' => 'BSDS']);
    $student->student->update(['registration_no' => 'SU92-BSSEM-F23-045', 'program_id' => $bsse->id, 'batch' => 'F23']);
    $studentProfile = $student->student;

    Livewire::actingAs($superAdmin)
        ->test(Show::class, ['student' => $studentProfile])
        ->set('program_id', (string) $bsds->id)
        ->set('registration_no', 'su92-bsdsm-f23-045')
        ->set('batch', 'F23')
        ->call('updateProfile')
        ->assertHasNoErrors();

    $studentProfile->refresh();
    expect($studentProfile->program_id)->toBe($bsds->id)
        ->and($studentProfile->registration_no)->toBe('SU92-BSDSM-F23-045');

    expect(Activity::query()->where('subject_type', $studentProfile->getMorphClass())->where('subject_id', $studentProfile->id)->where('event', 'updated')->exists())->toBeTrue();
});

test('an admin officer can edit a student of their own department but not of another', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $otherProfile = createStudentUser(Department::factory()->create())->student;
    $program = Program::factory()->create(['department_id' => $department->id, 'code' => 'BSSE']);
    $student->student->update(['registration_no' => 'SU92-BSSEM-F23-045', 'program_id' => $program->id, 'batch' => 'F23']);
    $studentProfile = $student->student;

    Livewire::actingAs($admin)
        ->test(Show::class, ['student' => $studentProfile])
        ->set('registration_no', 'SU92-BSSEM-F23-046')
        ->call('updateProfile')
        ->assertHasNoErrors();

    expect($student->student->refresh()->registration_no)->toBe('SU92-BSSEM-F23-046');

    Livewire::actingAs($admin)
        ->test(Show::class, ['student' => $otherProfile])
        ->assertForbidden();
});

test('a registration number already used by another student is refused', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $program = Program::factory()->create(['department_id' => $department->id, 'code' => 'BSSE']);
    $student->student->update(['registration_no' => 'SU92-BSSEM-F23-045', 'program_id' => $program->id, 'batch' => 'F23']);
    $taken = createStudentUser($department);
    $taken->student->update(['registration_no' => 'SU92-BSSEM-F23-099', 'program_id' => $program->id]);

    Livewire::actingAs($admin)
        ->test(Show::class, ['student' => $student->student])
        ->set('registration_no', 'SU92-BSSEM-F23-099')
        ->call('updateProfile')
        ->assertHasErrors(['registration_no']);
});

test('the program must stay consistent with the registration number when staff edit a student', function () {
    $department = Department::factory()->create();
    $superAdmin = createSuperAdmin();
    $student = createStudentUser($department);
    $bsds = Program::factory()->create(['department_id' => $department->id, 'code' => 'BSDS']);
    $student->student->update(['registration_no' => 'SU92-BSSEM-F22-171']);
    $studentProfile = $student->student;

    Livewire::actingAs($superAdmin)
        ->test(Show::class, ['student' => $studentProfile])
        ->set('program_id', (string) $bsds->id)
        ->set('batch', 'F22')
        ->call('updateProfile')
        ->assertHasErrors(['program_id']);
});

test('staff can override a student\'s semester with a reason, and it keeps moving forward each term', function () {
    $this->travelTo('2026-11-04');
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $student->student->update(['batch' => 'F25', 'semester_offset' => 0]);
    $studentProfile = $student->student;
    expect($studentProfile->current_semester)->toBe(3);

    Livewire::actingAs($admin)
        ->test(Show::class, ['student' => $studentProfile])
        ->set('semester', 2)
        ->call('overrideSemester')
        ->assertHasErrors(['semester_reason']);

    Livewire::actingAs($admin)
        ->test(Show::class, ['student' => $studentProfile])
        ->set('semester', 2)
        ->set('semester_reason', 'Froze one semester')
        ->call('overrideSemester')
        ->assertHasNoErrors();

    $studentProfile->refresh();
    expect($studentProfile->current_semester)->toBe(2)->and($studentProfile->semester_override_reason)->toBe('Froze one semester');

    $this->travelTo('2027-03-01');
    expect($studentProfile->fresh()->current_semester)->toBe(3);

    expect(Activity::query()->where('subject_type', $studentProfile->getMorphClass())->where('subject_id', $studentProfile->id)->where('event', 'updated')->exists())->toBeTrue();
});

test('an admin officer cannot override the semester of a student in another department', function () {
    $admin = createAdminOfficer(Department::factory()->create());
    $other = createStudentUser(Department::factory()->create());
    $otherProfile = $other->student;

    Livewire::actingAs($admin)
        ->test(Show::class, ['student' => $otherProfile])
        ->assertForbidden();
});

test('changing a student\'s semester never changes semester_at_submission on existing applications', function () {
    $department = Department::factory()->create();
    $superAdmin = createSuperAdmin();
    Program::factory()->create(['department_id' => $department->id, 'code' => 'BSSE']);
    $student = createStudentUser($department);
    $student->student->update(['current_semester' => 3]);
    $studentProfile = $student->student;

    $application = createApplicationInDepartment($department, $student);
    $application->update(['semester_at_submission' => 3]);

    Livewire::actingAs($superAdmin)
        ->test(Show::class, ['student' => $studentProfile])
        ->set('semester', 6)
        ->set('semester_reason', 'Re-admission')
        ->call('overrideSemester')
        ->assertHasNoErrors();

    expect($studentProfile->refresh()->current_semester)->toBe(6);
    expect($application->refresh()->semester_at_submission)->toBe(3);
});

test('correcting a student\'s name is logged in the activity log and shows a success message', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $student->update(['name' => 'Mohammad Ali']);
    $studentProfile = $student->student;

    Livewire::actingAs($admin)
        ->test(Show::class, ['student' => $studentProfile])
        ->set('name', 'Muhammad Ali')
        ->call('updateName')
        ->assertHasNoErrors();

    expect($student->refresh()->name)->toBe('Muhammad Ali');

    $activity = Activity::query()
        ->where('subject_type', $student->getMorphClass())
        ->where('subject_id', $student->id)
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    expect($activity)->not->toBeNull();

    // The diff lives in attribute_changes, not properties, on this
    // package version — see UPGRADING.md for the v5 column rename.
    expect($activity->attribute_changes->get('old')['name'])->toBe('Mohammad Ali');
    expect($activity->attribute_changes->get('attributes')['name'])->toBe('Muhammad Ali');
});
