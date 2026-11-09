<?php

use App\Livewire\Admin\Applications\Index;
use App\Models\Department;
use App\Models\Program;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

/**
 * Two departments with one application per student.
 *
 * @return array{admin: User, ownProgram: Program, otherDepartmentProgram: Program}
 */
function departmentsWithFilterableApplications(): array
{
    $department = Department::factory()->create();
    $otherDepartment = Department::factory()->create();
    $ownProgram = Program::factory()->create(['department_id' => $department->id, 'code' => 'BSSE']);
    $secondProgram = Program::factory()->create(['department_id' => $department->id, 'code' => 'BSDS']);
    $otherDepartmentProgram = Program::factory()->create(['department_id' => $otherDepartment->id, 'code' => 'BSCS']);

    $rows = [
        [$department, $ownProgram, 'F22', 'Own BSSE fall 22'],
        [$department, $secondProgram, 'F23', 'Own BSDS fall 23'],
        [$otherDepartment, $otherDepartmentProgram, 'F22', 'Other department fall 22'],
    ];

    foreach ($rows as [$rowDepartment, $program, $batch, $subject]) {
        $student = createStudentUser($rowDepartment);
        $student->student->update(['program_id' => $program->id, 'batch' => $batch]);
        createApplicationInDepartment($rowDepartment, $student)->update(['subject' => $subject]);
    }

    return [
        'admin' => createAdminOfficer($department),
        'ownProgram' => $ownProgram,
        'otherDepartmentProgram' => $otherDepartmentProgram,
    ];
}

test('the batch filter shows only matching students and never another department', function () {
    ['admin' => $admin] = departmentsWithFilterableApplications();

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->set('batch', 'F22')
        ->assertSee('Own BSSE fall 22')
        ->assertDontSee('Own BSDS fall 23')
        ->assertDontSee('Other department fall 22');
});

test('the program filter shows only matching students and never another department', function () {
    ['admin' => $admin, 'ownProgram' => $program] = departmentsWithFilterableApplications();

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->set('program_id', (string) $program->id)
        ->assertSee('Own BSSE fall 22')
        ->assertDontSee('Own BSDS fall 23')
        ->assertDontSee('Other department fall 22');
});

test('filtering by another department program id never reveals that department applications', function () {
    ['admin' => $admin, 'otherDepartmentProgram' => $program] = departmentsWithFilterableApplications();

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->set('program_id', (string) $program->id)
        ->assertDontSee('Other department fall 22');
});

test('the program and batch filters combine', function () {
    ['admin' => $admin, 'ownProgram' => $program] = departmentsWithFilterableApplications();

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->set('program_id', (string) $program->id)
        ->set('batch', 'F23')
        ->assertDontSee('Own BSSE fall 22')
        ->assertDontSee('Own BSDS fall 23')
        ->assertDontSee('Other department fall 22');
});
