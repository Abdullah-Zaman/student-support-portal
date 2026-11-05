<?php

use App\Enums\StudentEmailType;
use App\Enums\UserStatus;
use App\Models\Department;
use App\Notifications\ApplicationClosed;
use App\Notifications\ApplicationSubmitted;
use App\Notifications\StudentVerificationReviewed;
use App\Support\StudentEmailSettings;

beforeEach(function () {
    createRoles();
    $this->department = Department::factory()->create();
    $this->student = createStudentUser($this->department);
    $this->application = createApplicationInDepartment($this->department, $this->student);
});

test('student emails are sent by default', function () {
    expect((new ApplicationSubmitted($this->application))->via($this->student))->toBe(['database', 'mail']);
});

test('the master switch stops every student email but keeps the bell', function () {
    StudentEmailSettings::setMaster($this->department->id, false);

    expect((new ApplicationClosed($this->application))->via($this->student))->toBe(['database'])
        ->and((new StudentVerificationReviewed(StudentVerificationReviewed::APPROVED))->via($this->student))->toBe(['database']);
});

test('switching off one type only stops that type', function () {
    StudentEmailSettings::setType($this->department->id, StudentEmailType::Closed, false);

    expect((new ApplicationClosed($this->application))->via($this->student))->toBe(['database'])
        ->and((new ApplicationSubmitted($this->application))->via($this->student))->toBe(['database', 'mail']);
});

test('the settings of one department do not affect another', function () {
    StudentEmailSettings::setMaster(Department::factory()->create()->id, false);

    expect((new ApplicationClosed($this->application))->via($this->student))->toBe(['database', 'mail']);
});

test('a student whose emails were stopped gets only the bell', function () {
    $this->student->student->update(['emails_stopped_at' => now()]);

    expect((new ApplicationClosed($this->application))->via($this->student->fresh()))->toBe(['database']);

    $this->student->student->update(['emails_stopped_at' => null]);

    expect((new ApplicationClosed($this->application))->via($this->student->fresh()))->toBe(['database', 'mail']);
});

test('a suspended student still gets only the bell', function () {
    $this->student->update(['status' => UserStatus::Suspended]);

    expect((new ApplicationClosed($this->application))->via($this->student->fresh()))->toBe(['database']);
});
