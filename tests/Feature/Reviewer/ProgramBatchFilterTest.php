<?php

use App\Enums\ForwardTarget;
use App\Livewire\Reviewer\Applications\Index;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

/**
 * Forwards one application per student to the given target. The last row
 * belongs to a department outside the reviewer's scope.
 *
 * @return array{ownProgram: Program, outsiderProgram: Program}
 */
function forwardFilterableApplications(Department $department, Department $outsiderDepartment, User $from, ForwardTarget $target): array
{
    $ownProgram = Program::factory()->create(['department_id' => $department->id, 'code' => 'BSSE']);
    $secondProgram = Program::factory()->create(['department_id' => $department->id, 'code' => 'BSDS']);
    $outsiderProgram = Program::factory()->create(['department_id' => $outsiderDepartment->id, 'code' => 'BSCS']);

    $rows = [
        [$department, $ownProgram, 'F22', 'Visible BSSE fall 22', $from],
        [$department, $secondProgram, 'F23', 'Visible BSDS fall 23', $from],
        [$outsiderDepartment, $outsiderProgram, 'F22', 'Outsider fall 22', createAdminOfficer($outsiderDepartment)],
    ];

    foreach ($rows as [$rowDepartment, $program, $batch, $subject, $sender]) {
        $student = createStudentUser($rowDepartment);
        $student->student->update(['program_id' => $program->id, 'batch' => $batch]);
        $application = createApplicationInDepartment($rowDepartment, $student);
        $application->update(['subject' => $subject]);
        recordForward($application, $target, $sender);
    }

    return ['ownProgram' => $ownProgram, 'outsiderProgram' => $outsiderProgram];
}

test('an HOD can filter forwarded applications by batch and program without seeing another department', function () {
    $department = Department::factory()->create();
    $hod = createHod($department);
    ['ownProgram' => $program] = forwardFilterableApplications($department, Department::factory()->create(), createAdminOfficer($department), ForwardTarget::Hod);

    Livewire::actingAs($hod)->test(Index::class)
        ->set('batch', 'F22')
        ->assertSee('Visible BSSE fall 22')
        ->assertDontSee('Visible BSDS fall 23')
        ->assertDontSee('Outsider fall 22')
        ->set('batch', '')
        ->set('program_id', (string) $program->id)
        ->assertSee('Visible BSSE fall 22')
        ->assertDontSee('Visible BSDS fall 23')
        ->assertDontSee('Outsider fall 22');
});

test('an HOD filtering by another department program never sees that department applications', function () {
    $department = Department::factory()->create();
    $hod = createHod($department);
    ['outsiderProgram' => $program] = forwardFilterableApplications($department, Department::factory()->create(), createAdminOfficer($department), ForwardTarget::Hod);

    Livewire::actingAs($hod)->test(Index::class)
        ->set('program_id', (string) $program->id)
        ->assertDontSee('Outsider fall 22');
});

test('a Dean can filter forwarded applications by batch and program without seeing another faculty', function () {
    $faculty = Faculty::factory()->create();
    $department = Department::factory()->create(['faculty_id' => $faculty->id]);
    $dean = createDean($faculty);
    ['ownProgram' => $program] = forwardFilterableApplications($department, Department::factory()->create(), createAdminOfficer($department), ForwardTarget::Dean);

    Livewire::actingAs($dean)->test(Index::class)
        ->set('batch', 'F22')
        ->assertSee('Visible BSSE fall 22')
        ->assertDontSee('Visible BSDS fall 23')
        ->assertDontSee('Outsider fall 22')
        ->set('batch', '')
        ->set('program_id', (string) $program->id)
        ->assertSee('Visible BSSE fall 22')
        ->assertDontSee('Visible BSDS fall 23')
        ->assertDontSee('Outsider fall 22');
});

test('a Dean filtering by another faculty program never sees that faculty applications', function () {
    $faculty = Faculty::factory()->create();
    $department = Department::factory()->create(['faculty_id' => $faculty->id]);
    $dean = createDean($faculty);
    ['outsiderProgram' => $program] = forwardFilterableApplications($department, Department::factory()->create(), createAdminOfficer($department), ForwardTarget::Dean);

    Livewire::actingAs($dean)->test(Index::class)
        ->set('program_id', (string) $program->id)
        ->assertDontSee('Outsider fall 22');
});
