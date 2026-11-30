<?php

use App\Enums\ApplicationEventType;
use App\Enums\CorrespondenceParty;
use App\Enums\CorrespondenceType;
use App\Enums\ForwardTarget;
use App\Enums\MessageType;
use App\Models\Announcement;
use App\Models\ApplicationAttachment;
use App\Models\ApplicationEvent;
use App\Models\ApplicationMessage;
use App\Models\CorrespondenceMessage;
use App\Models\Department;
use App\Models\InternalNote;
use App\Models\Office;
use App\Models\OfficeContact;
use App\Models\Student;
use App\Models\StudentVerification;
use App\Models\SupportRequest;
use App\Models\TimetableClass;
use App\Models\TimetableVersion;
use App\Notifications\NewApplicationSubmitted;
use Illuminate\Database\Eloquent\Model;

beforeEach(function () {
    createRoles();
    Model::preventLazyLoading();
    config(['portal.allow_test_user_creation' => true]);
});

/**
 * One department with several rows of everything the pages list, plus one
 * user of every role.
 *
 * @return array<string, mixed>
 */
function smokeWorld(): array
{
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $hod = createHod($department);
    $dean = createDean($department->faculty);
    $superAdmin = createSuperAdmin();
    $student = createStudentUser($department);

    $version = TimetableVersion::factory()->published()->create(['department_id' => $department->id, 'uploaded_by' => $admin->id]);
    TimetableClass::factory()->count(3)->forSections(['BSSE-3A'])->create(['timetable_version_id' => $version->id]);
    TimetableVersion::factory()->archived()->create(['department_id' => $department->id, 'uploaded_by' => $admin->id]);

    $applications = [];
    for ($i = 0; $i < 4; $i++) {
        $owner = $i % 2 === 0 ? $student : createStudentUser($department);
        $application = createApplicationInDepartment($department, $owner);
        $applications[] = $application;

        foreach ([ApplicationEventType::Submitted, ApplicationEventType::StatusChanged, ApplicationEventType::MessageSent] as $type) {
            ApplicationEvent::create(['application_id' => $application->id, 'user_id' => $admin->id, 'event_type' => $type, 'visible_to_student' => true]);
        }
        foreach ([MessageType::Message, MessageType::InfoRequest] as $type) {
            ApplicationMessage::create(['application_id' => $application->id, 'sender_id' => $admin->id, 'type' => $type, 'body' => 'Please check.']);
        }
        ApplicationAttachment::factory()->create(['application_id' => $application->id, 'uploaded_by' => $owner->id]);
        InternalNote::factory()->create(['application_id' => $application->id, 'admin_id' => $admin->id]);

        recordForward($application, ForwardTarget::Hod, $admin, 'Please advise.', $hod);
        recordForward($application, ForwardTarget::Dean, $hod, 'Over to you.', $dean);

        foreach ([[$hod, CorrespondenceParty::Hod, $admin, CorrespondenceParty::AdminOfficer], [$admin, CorrespondenceParty::AdminOfficer, $hod, CorrespondenceParty::Hod]] as [$author, $from, $to, $toParty]) {
            CorrespondenceMessage::factory()->create([
                'application_id' => $application->id,
                'type' => CorrespondenceType::Reply,
                'author_id' => $author->id,
                'from_party' => $from,
                'to_party' => $toParty,
                'to_user_id' => $to->id,
            ]);
        }

        foreach ([$student, $admin, $hod, $dean, $superAdmin] as $user) {
            $user->notify(new NewApplicationSubmitted($application));
        }
    }

    Announcement::factory()->count(3)->create(['department_id' => $department->id, 'created_by' => $admin->id]);
    Office::factory()->count(3)->create(['department_id' => $department->id])
        ->each(fn (Office $office) => OfficeContact::factory()->count(2)->create(['office_id' => $office->id]));
    StudentVerification::factory()->count(2)->needsReview()->create();
    $supportRequests = SupportRequest::factory()->count(2)->create(['reporter_id' => $admin->id]);

    return compact('department', 'admin', 'hod', 'dean', 'superAdmin', 'student', 'version', 'applications', 'supportRequests');
}

/**
 * @param  array<string, mixed>  $world
 * @return array<int, string>
 */
function smokeUrls(string $role, array $world): array
{
    $application = $world['applications'][0];
    $otherStudent = Student::query()->withoutGlobalScopes()->where('user_id', '!=', $world['student']->id)->firstOrFail();
    $version = $world['version'];
    $support = $world['supportRequests'][0];

    return match ($role) {
        'student' => [
            route('student.dashboard'), route('student.profile'),
            route('student.applications.index'), route('student.applications.create'),
            route('student.applications.show', $application),
            route('student.notifications.index'), route('student.announcements.index'),
            route('student.timetable'), route('student.timetable.explorer'),
            route('student.counseling-hours'),
        ],
        'admin' => [
            route('admin.dashboard'), route('admin.applications.index'),
            route('admin.applications.show', $application), route('admin.closed'), route('admin.inbox'),
            route('admin.students.index'), route('admin.students.show', $otherStudent),
            route('admin.verifications.index'), route('admin.notifications.index'),
            route('admin.announcements.index'), route('admin.timetable.index'),
            route('admin.timetable.show', $version), route('admin.offices.index'),
            route('admin.counseling-hours.index'),
            route('admin.categories.index'), route('admin.registrar-settings'),
            route('support.index'), route('support.create'), route('support.show', $support),
            route('profile.edit'),
        ],
        'super admin' => [
            route('super-admin.dashboard'), route('super-admin.admins.index'),
            route('super-admin.reviewers.index'), route('super-admin.test-users.create'),
            route('super-admin.support.index'), route('super-admin.support.show', $support),
            route('super-admin.faculties.index'), route('super-admin.departments.index'),
            route('super-admin.programs.index'), route('super-admin.registration-formats.index'),
            route('super-admin.students.index'), route('super-admin.students.show', $otherStudent),
            route('super-admin.announcements.index'),
            route('super-admin.timetable.index'), route('super-admin.timetable.show', $version),
            route('super-admin.insights.preview'),
            route('super-admin.notifications.index'),
            route('super-admin.audit-log.index'),
            route('profile.edit'),
        ],
        'hod', 'dean' => [
            route("$role.dashboard"), route("$role.applications.index"),
            route("$role.applications.show", $application), route("$role.closed"), route("$role.inbox"),
            route("$role.notifications.index"), route('support.index'), route('support.create'),
            route('profile.edit'),
            ...($role === 'hod' ? [route('hod.announcements.index')] : []),
        ],
    };
}

test('every GET page opens without an error for each role', function (string $role) {
    $world = smokeWorld();
    $user = match ($role) {
        'student' => $world['student'],
        'admin' => $world['admin'],
        'super admin' => $world['superAdmin'],
        'hod' => $world['hod'],
        'dean' => $world['dean'],
    };

    $this->actingAs($user);

    foreach (smokeUrls($role, $world) as $url) {
        $response = $this->get($url);

        expect($response->status())->toBe(200, "$role: $url returned {$response->status()}");
    }
})->with(['student', 'admin', 'super admin', 'hod', 'dean']);
