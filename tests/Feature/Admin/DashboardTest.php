<?php

use App\Enums\ApplicationPriority;
use App\Enums\ApplicationStatus;
use App\Enums\MessageType;
use App\Models\Application;
use App\Models\ApplicationCategory;
use App\Models\ApplicationMessage;
use App\Models\Department;

beforeEach(function () {
    createRoles();
});

test('the dashboard shows real kpi counts scoped to the admin\'s department', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $category = ApplicationCategory::factory()->create(['department_id' => $department->id]);

    Application::factory()->create([
        'student_id' => $student->student->id,
        'department_id' => $department->id,
        'category_id' => $category->id,
        'status' => ApplicationStatus::Submitted,
    ]);
    Application::factory()->create([
        'student_id' => $student->student->id,
        'department_id' => $department->id,
        'category_id' => $category->id,
        'status' => ApplicationStatus::InProgress,
        'priority' => ApplicationPriority::Urgent,
    ]);

    // An application in another department must never affect these counts.
    $otherDepartment = Department::factory()->create();
    $otherStudent = createStudentUser($otherDepartment);
    $otherCategory = ApplicationCategory::factory()->create(['department_id' => $otherDepartment->id]);
    Application::factory()->create([
        'student_id' => $otherStudent->student->id,
        'department_id' => $otherDepartment->id,
        'category_id' => $otherCategory->id,
        'status' => ApplicationStatus::Submitted,
    ]);

    $response = $this->actingAs($admin)->get(route('admin.dashboard'));

    $response->assertOk();
    $response->assertViewHas('stats', function (array $stats) {
        return $stats['new'] === 1 && $stats['in_progress'] === 1 && $stats['urgent'] === 1;
    });
});

test('an application with an unread student response appears in needs attention', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $category = ApplicationCategory::factory()->create(['department_id' => $department->id]);

    $application = Application::factory()->create([
        'student_id' => $student->student->id,
        'department_id' => $department->id,
        'category_id' => $category->id,
        'status' => ApplicationStatus::UnderReview,
        'priority' => ApplicationPriority::Normal,
        'updated_at' => now(),
    ]);

    ApplicationMessage::create([
        'application_id' => $application->id,
        'sender_id' => $student->id,
        'type' => MessageType::StudentResponse->value,
        'body' => 'Here is my response.',
    ]);

    $response = $this->actingAs($admin)->get(route('admin.dashboard'));

    $response->assertOk();
    $response->assertViewHas('needsAttention', function ($needsAttention) use ($application) {
        return $needsAttention->contains('id', $application->id);
    });
});

test('an urgent application still appears in needs attention when five older stale ones exist', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $category = ApplicationCategory::factory()->create(['department_id' => $department->id]);

    Application::factory()->count(5)->create([
        'student_id' => $student->student->id,
        'department_id' => $department->id,
        'category_id' => $category->id,
        'status' => ApplicationStatus::UnderReview,
        'priority' => ApplicationPriority::Normal,
        'updated_at' => now()->subDays(30),
    ]);

    $urgent = Application::factory()->create([
        'student_id' => $student->student->id,
        'department_id' => $department->id,
        'category_id' => $category->id,
        'status' => ApplicationStatus::UnderReview,
        'priority' => ApplicationPriority::Urgent,
        'updated_at' => now(),
    ]);

    $response = $this->actingAs($admin)->get(route('admin.dashboard'));

    $response->assertOk();
    $response->assertViewHas('needsAttention', fn ($list) => $list->count() === 5 && $list->first()->is($urgent));
});

test('the dashboard shows a greeting', function () {
    $admin = createAdminOfficer();
    $admin->update(['name' => 'SE Admin Officer']);

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee(', Admin Officer', false);
});

test('the needs attention line uses the real total, not the capped list', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $category = ApplicationCategory::factory()->create(['department_id' => $department->id]);

    Application::factory()->count(7)->create([
        'student_id' => $student->student->id,
        'department_id' => $department->id,
        'category_id' => $category->id,
        'status' => ApplicationStatus::UnderReview,
        'priority' => ApplicationPriority::Urgent,
    ]);

    $otherDepartment = Department::factory()->create();
    $otherStudent = createStudentUser($otherDepartment);
    Application::factory()->create([
        'student_id' => $otherStudent->student->id,
        'department_id' => $otherDepartment->id,
        'category_id' => ApplicationCategory::factory()->create(['department_id' => $otherDepartment->id])->id,
        'status' => ApplicationStatus::UnderReview,
        'priority' => ApplicationPriority::Urgent,
    ]);

    $response = $this->actingAs($admin)->get(route('admin.dashboard'));

    $response->assertOk()->assertSee('7 applications need your attention.');
    $response->assertViewHas('needsAttention', fn ($list) => $list->count() === 5);
});
