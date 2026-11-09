<?php

use App\Livewire\Admin\Students\Index;
use App\Livewire\Student\Profile as StudentProfile;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Support\StudentSemester;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\FacultySeeder;

beforeEach(function () {
    createRoles();
});

test('the semester follows the batch in Fall 2026', function (string $batch, int $expected) {
    $this->travelTo('2026-11-04');

    expect((new Student(['batch' => $batch]))->current_semester)->toBe($expected);
})->with([
    'F26' => ['F26', 1],
    'F25' => ['F25', 3],
    'F24' => ['F24', 5],
    'F23' => ['F23', 7],
    'S26' => ['S26', 2],
    'S25' => ['S25', 4],
    'S24' => ['S24', 6],
    'S23' => ['S23', 8],
]);

test('the semester changes when the term changes, and summer does not count', function () {
    $student = new Student(['batch' => 'F25']);

    $this->travelTo('2027-01-31');
    expect($student->current_semester)->toBe(3);

    $this->travelTo('2027-02-01');
    expect($student->current_semester)->toBe(4);

    $this->travelTo('2027-07-31');
    expect($student->current_semester)->toBe(4);

    $this->travelTo('2027-08-01');
    expect($student->current_semester)->toBe(5);
});

test('the term months come from the settings', function () {
    Setting::set(StudentSemester::FALL_START_SETTING, '9');
    Setting::set(StudentSemester::SPRING_START_SETTING, '3');

    $this->travelTo('2026-08-15');
    expect(StudentSemester::isFutureBatch('F26'))->toBeTrue();

    $this->travelTo('2026-09-01');
    expect((new Student(['batch' => 'F26']))->current_semester)->toBe(1);
});

test('a batch in the future is refused at registration', function () {
    seedAcademicStructure();
    $this->travelTo('2026-11-04');

    $this->post(route('register.store'), [
        'name' => 'Future Student', 'program' => 'BSSE', 'registration_no' => 'SU92-BSSEM-F27-171',
        'email' => 'su92-bssem-f27-171@superior.edu.pk',
        'password' => 'quiet-river-42', 'password_confirmation' => 'quiet-river-42',
    ])->assertSessionHasErrors('registration_no');

    expect(Student::query()->count())->toBe(0);

    $this->post(route('register.store'), [
        'name' => 'Current Student', 'program' => 'BSSE', 'registration_no' => 'SU92-BSSEM-F26-171',
        'email' => 'su92-bssem-f26-171@superior.edu.pk',
        'password' => 'quiet-river-42', 'password_confirmation' => 'quiet-river-42',
    ])->assertSessionHasNoErrors();

    expect(Student::query()->sole()->current_semester)->toBe(1);
});

test('a student past the programme length shows the last semester and is flagged', function () {
    $this->travelTo('2026-11-04');

    $student = new Student(['batch' => 'F21']);

    expect($student->current_semester)->toBe(8)
        ->and($student->uncappedSemester())->toBe(11)
        ->and($student->isBeyondNormalDuration())->toBeTrue()
        ->and((new Student(['batch' => 'F22']))->isBeyondNormalDuration())->toBeTrue()
        ->and((new Student(['batch' => 'S23']))->isBeyondNormalDuration())->toBeFalse();
});

test('the staff students list filters by the computed semester and flags students beyond duration', function () {
    $this->travelTo('2026-11-04');
    $admin = createSuperAdmin();
    $third = createStudentUser();
    $third->student->update(['batch' => 'F25', 'semester_offset' => 0]);
    $old = createStudentUser();
    $old->student->update(['batch' => 'F20', 'semester_offset' => 0]);

    Livewire\Livewire::actingAs($admin)
        ->test(Index::class)
        ->set('semester', '3')
        ->assertSee($third->student->registration_no)
        ->assertDontSee($old->student->registration_no)
        ->set('semester', '8')
        ->assertSee($old->student->registration_no)
        ->assertSee('Check status')
        ->assertDontSee($third->student->registration_no);
});

test('a student cannot change their own name from the settings profile', function () {
    $student = createStudentUser();

    $this->actingAs($student)->get(route('profile.edit'))->assertRedirect(route('student.profile'));

    expect(method_exists(StudentProfile::class, 'updateName'))->toBeFalse();
});

test('the Super Admin name comes from the seeding config', function () {
    $this->seed([FacultySeeder::class, DepartmentSeeder::class]);

    $this->seed(AdminUserSeeder::class);

    expect(User::query()->where('email', config('seeding.super_admin.email'))->value('name'))->toBe('Abdullah Zaman');

    config(['seeding.super_admin.name' => 'Another Person']);
    $this->seed(AdminUserSeeder::class);

    expect(User::query()->where('email', config('seeding.super_admin.email'))->value('name'))->toBe('Another Person');
});
