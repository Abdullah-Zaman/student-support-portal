<?php

use App\Livewire\Admin\CounselingSchedules\Index;
use App\Models\Department;
use App\Models\TimetableClass;
use App\Models\TimetableVersion;
use App\Support\Timetable\TimetableExplorer;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    $this->department = Department::factory()->create();
    $this->version = TimetableVersion::factory()->published()->create(['department_id' => $this->department->id]);
});

test('combined teacher cells are split on title commas only', function (string $cell, array $expected) {
    expect(TimetableExplorer::splitTeachers($cell))->toBe($expected);
})->with([
    'team taught' => ['Ms. Aimen Fatima, Ms. Asma Abubakar, Mr. Rafaqat Ali', ['Ms. Aimen Fatima', 'Ms. Asma Abubakar', 'Mr. Rafaqat Ali']],
    'no space after title' => ['Mr.Ali Shan', ['Mr. Ali Shan']],
    'single teacher' => ['Dr. Sara Khan', ['Dr. Sara Khan']],
    'comma inside a name' => ['Dr. Sara Khan, PhD, Mr.Ali Shan', ['Dr. Sara Khan, PhD', 'Mr. Ali Shan']],
]);

test('the counseling teacher dropdown lists each teacher once', function () {
    foreach (['Ms. Aimen Fatima, Ms. Asma Abubakar, Mr. Rafaqat Ali', 'Ms. Aimen Fatima', 'Mr.Ali Shan', 'Mr. Ali Shan'] as $teacher) {
        TimetableClass::factory()->forSections(['BSSE-3A'])->create(['timetable_version_id' => $this->version->id, 'teacher' => $teacher]);
    }

    Livewire::actingAs(createAdminOfficer($this->department))->test(Index::class)
        ->assertSet('teacherNames', ['Mr. Ali Shan', 'Mr. Rafaqat Ali', 'Ms. Aimen Fatima', 'Ms. Asma Abubakar'])
        ->assertOk();
});
