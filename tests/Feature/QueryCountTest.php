<?php

use App\Enums\ApplicationEventType;
use App\Enums\CorrespondenceParty;
use App\Enums\CorrespondenceType;
use App\Enums\ForwardTarget;
use App\Enums\MessageType;
use App\Models\Application;
use App\Models\ApplicationAttachment;
use App\Models\ApplicationEvent;
use App\Models\ApplicationMessage;
use App\Models\CorrespondenceMessage;
use App\Models\Department;
use App\Models\InternalNote;
use App\Models\Office;
use App\Models\OfficeContact;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    createRoles();
    Model::preventLazyLoading();
});

/**
 * Number of queries the callback runs.
 */
function queriesDuring(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

/**
 * A department with an Admin Officer, HOD and student, and a helper that
 * adds more applications, each with events, messages, an attachment, an
 * internal note, a forward to the HOD and a back-and-forth of replies.
 *
 * @return array{department: Department, admin: User, hod: User, student: User, grow: Closure}
 */
function queryCountWorld(): array
{
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $hod = createHod($department);
    $student = createStudentUser($department);

    $grow = function (int $applications, int $replies = 2) use ($department, $admin, $hod, $student): void {
        for ($i = 0; $i < $applications; $i++) {
            $owner = $i % 2 === 0 ? $student : createStudentUser($department);
            $application = createApplicationInDepartment($department, $owner);

            foreach ([ApplicationEventType::Submitted, ApplicationEventType::StatusChanged, ApplicationEventType::MessageSent] as $type) {
                ApplicationEvent::create([
                    'application_id' => $application->id,
                    'user_id' => $admin->id,
                    'event_type' => $type,
                    'visible_to_student' => true,
                ]);
            }

            foreach ([MessageType::Message, MessageType::InfoRequest] as $type) {
                ApplicationMessage::create([
                    'application_id' => $application->id,
                    'sender_id' => $admin->id,
                    'type' => $type,
                    'body' => 'Please check.',
                ]);
            }

            ApplicationAttachment::factory()->create(['application_id' => $application->id, 'uploaded_by' => $owner->id]);
            InternalNote::factory()->create(['application_id' => $application->id, 'admin_id' => $admin->id]);

            recordForward($application, ForwardTarget::Hod, $admin, 'Please advise.', $hod);

            for ($r = 0; $r < $replies; $r++) {
                CorrespondenceMessage::factory()->create([
                    'application_id' => $application->id,
                    'type' => CorrespondenceType::Reply,
                    'author_id' => $r % 2 === 0 ? $hod->id : $admin->id,
                    'from_party' => $r % 2 === 0 ? CorrespondenceParty::Hod : CorrespondenceParty::AdminOfficer,
                    'to_party' => $r % 2 === 0 ? CorrespondenceParty::AdminOfficer : CorrespondenceParty::Hod,
                    'to_user_id' => $r % 2 === 0 ? $admin->id : $hod->id,
                ]);
            }
        }
    };

    return compact('department', 'admin', 'hod', 'student', 'grow');
}

/**
 * Open the route as the user once to warm caches, then count the queries
 * of a second request.
 */
function queriesToVisit(User $user, string $url): int
{
    test()->actingAs($user)->get($url)->assertOk();

    return queriesDuring(fn () => test()->actingAs($user)->get($url)->assertOk());
}

test('the query count of the main pages does not grow with the number of rows', function (string $page) {
    ['admin' => $admin, 'hod' => $hod, 'student' => $student, 'grow' => $grow] = queryCountWorld();
    $grow(3);

    $urlFor = function () use ($page, $admin, $hod, $student): array {
        $application = Application::query()->withoutGlobalScopes()->where('student_id', $student->student->id)->oldest('id')->firstOrFail();
        $conversation = $application->conversations()->withoutGlobalScopes()->first();

        return match ($page) {
            'student dashboard' => [$student, route('student.dashboard')],
            'student applications' => [$student, route('student.applications.index')],
            'student application' => [$student, route('student.applications.show', $application)],
            'admin dashboard' => [$admin, route('admin.dashboard')],
            'admin applications' => [$admin, route('admin.applications.index')],
            'admin application' => [$admin, route('admin.applications.show', $application)],
            'admin inbox' => [$admin, route('admin.inbox')],
            'hod dashboard' => [$hod, route('hod.dashboard')],
            'hod applications' => [$hod, route('hod.applications.index')],
            'hod inbox' => [$hod, route('hod.inbox')],
            'hod application' => [$hod, route('hod.applications.show', $application)],
            'hod conversation' => [$hod, route('hod.applications.show', $application).'?conversation='.$conversation?->id],
        };
    };

    [$user, $url] = $urlFor();
    $few = queriesToVisit($user, $url);

    $grow(20, 6);

    [$user, $url] = $urlFor();
    $many = queriesToVisit($user, $url);

    expect($many)->toBe($few);
})->with([
    'student dashboard',
    'student applications',
    'student application',
    'admin dashboard',
    'admin applications',
    'admin application',
    'admin inbox',
    'hod dashboard',
    'hod applications',
    'hod inbox',
    'hod application',
    'hod conversation',
]);

test('the Dean lists do not grow with the number of rows', function (string $page) {
    ['department' => $department, 'grow' => $grow, 'admin' => $admin] = queryCountWorld();
    $dean = createDean($department->faculty);
    $grow(3);
    $forwardToDean = function () use ($department, $admin, $dean): void {
        Application::query()->withoutGlobalScopes()->where('department_id', $department->id)->each(function (Application $application) use ($admin, $dean): void {
            if ($application->forwarded_to !== ForwardTarget::Dean) {
                recordForward($application, ForwardTarget::Dean, $admin, 'For the Dean.', $dean);
            }
        });
    };
    $forwardToDean();
    $url = fn () => $page === 'dashboard' ? route('dean.dashboard') : ($page === 'inbox' ? route('dean.inbox') : route('dean.applications.index'));

    $few = queriesToVisit($dean, $url());
    $grow(20, 4);
    $forwardToDean();
    $many = queriesToVisit($dean, $url());

    expect($many)->toBe($few);
})->with(['dashboard', 'applications', 'inbox']);

test('the Offices page does not query per office or contact', function () {
    ['department' => $department, 'admin' => $admin] = queryCountWorld();
    $addOffices = function (int $offices) use ($department): void {
        Office::factory()->count($offices)->create(['department_id' => $department->id])
            ->each(fn (Office $office) => OfficeContact::factory()->count(3)->create(['office_id' => $office->id]));
    };

    $addOffices(2);
    $few = queriesToVisit($admin, route('admin.offices.index'));
    $addOffices(8);
    $many = queriesToVisit($admin, route('admin.offices.index'));

    expect($many)->toBe($few);
});
