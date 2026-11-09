<?php

use App\Models\Application;
use App\Models\ApplicationAttachment;
use App\Models\ApplicationCategory;
use App\Models\Department;
use App\Models\SupportRequest;
use App\Models\SystemAlert;

beforeEach(function () {
    createRoles();
});

function ulidApplicationFor(Department $department, $studentUser): Application
{
    return Application::factory()->create([
        'student_id' => $studentUser->student->id,
        'department_id' => $department->id,
        'category_id' => ApplicationCategory::factory()->create(['department_id' => $department->id])->id,
    ]);
}

test('new records get a lowercase ULID while the integer id stays the primary key', function () {
    $department = Department::factory()->create();
    $student = createStudentUser($department);
    $application = ulidApplicationFor($department, $student);
    $alert = SystemAlert::factory()->create();

    foreach ([$student, $student->student, $application, $alert] as $model) {
        expect($model->ulid)->toMatch('/^[0-9a-hjkmnp-tv-z]{26}$/')
            ->and($model->getRouteKeyName())->toBe('ulid')
            ->and($model->getKey())->toBeInt();
    }
});

test('application and student pages open by ULID and the old integer URL is a 404', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $application = ulidApplicationFor($department, $student);

    $this->actingAs($admin)->get(route('admin.applications.show', $application))->assertOk();
    $this->actingAs($admin)->get('/admin/applications/'.$application->id)->assertNotFound();

    $this->actingAs($admin)->get(route('admin.students.show', $student->student))->assertOk();
    $this->actingAs($admin)->get('/admin/students/'.$student->student->id)->assertNotFound();

    $this->actingAs($student)->get(route('student.applications.show', $application))->assertOk();
    $this->actingAs($student)->get('/student/applications/'.$application->id)->assertNotFound();
});

test('attachment downloads work by ULID and the old integer URL is a 404', function () {
    $department = Department::factory()->create();
    $student = createStudentUser($department);
    $application = ulidApplicationFor($department, $student);
    $attachment = ApplicationAttachment::factory()->create(['application_id' => $application->id, 'uploaded_by' => $student->id]);

    expect(route('applications.attachments.show', $attachment))->toContain($attachment->ulid);

    $this->actingAs($student)->get('/applications/attachments/'.$attachment->id)->assertNotFound();
});

test('support request pages open by ULID and the old integer URL is a 404', function () {
    $superAdmin = createSuperAdmin();
    $supportRequest = SupportRequest::factory()->create();

    $this->actingAs($superAdmin)->get(route('super-admin.support.show', $supportRequest))->assertOk();
    $this->actingAs($superAdmin)->get('/super-admin/support-requests/'.$supportRequest->id)->assertNotFound();
});
