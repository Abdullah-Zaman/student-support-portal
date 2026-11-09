<?php

use App\Enums\ApplicationStatus;
use App\Enums\ClosedVisibilityPeriod;
use App\Enums\ForwardTarget;
use App\Livewire\Staff\Closed\Index;
use App\Livewire\SuperAdmin\Settings\Edit;
use App\Models\Application;
use App\Models\ApplicationClosedVisibility;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Setting;
use App\Models\User;
use App\Support\ClosedApplications;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/**
 * The rendered Closed page for the user on the given tab.
 */
function closedPageHtml(User $user, string $tab = 'recent'): string
{
    return Livewire::actingAs($user)->test(Index::class, ['tab' => $tab])->html();
}

beforeEach(function () {
    createRoles();
});

/**
 * A finished application of the student, finished the given days ago.
 */
function numbered(Application $application): Application
{
    $application->update(['application_no' => sprintf('SE-2026-%06d', $application->id)]);

    return $application->refresh();
}

function finishedApplication(Application $application, ApplicationStatus $status = ApplicationStatus::Closed, int $daysAgo = 0): Application
{
    numbered($application);
    $application->update(['status' => $status]);
    $application->forceFill(['finished_at' => now()->subDays($daysAgo)])->save();

    return $application->refresh();
}

test('finished_at is stamped on finishing, restamped by a later finish and cleared when reopened', function () {
    $department = Department::factory()->create();
    $application = createApplicationForStudent(createStudentUser($department));

    expect($application->finished_at)->toBeNull();

    $application->update(['status' => ApplicationStatus::Resolved]);
    expect($application->refresh()->finished_at)->not->toBeNull();

    $this->travel(2)->days();
    $application->update(['status' => ApplicationStatus::Closed]);
    expect($application->refresh()->finished_at->isToday())->toBeTrue();

    $application->update(['status' => ApplicationStatus::InProgress]);
    expect($application->refresh()->finished_at)->toBeNull();

    $application->update(['status' => ApplicationStatus::Rejected]);
    expect($application->refresh()->finished_at)->not->toBeNull();
});

test('finished applications leave the HOD and Dean dashboards', function () {
    $faculty = Faculty::factory()->create();
    $department = Department::factory()->create(['faculty_id' => $faculty->id]);
    $hod = createHod($department);
    $admin = createAdminOfficer($department);

    $open = numbered(createApplicationForStudent(createStudentUser($department)));
    $done = finishedApplication(createApplicationForStudent(createStudentUser($department)));
    recordForward($open, ForwardTarget::Hod, $admin, to: $hod);
    recordForward($done, ForwardTarget::Hod, $admin, to: $hod);

    $this->actingAs($hod)->get(route('hod.dashboard'))
        ->assertOk()
        ->assertSee($open->application_no)
        ->assertDontSee($done->application_no);
});

test('finished applications never count as open or needing attention on the admin dashboard', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $done = finishedApplication(createApplicationForStudent(createStudentUser($department)));
    $done->forceFill(['priority' => 'urgent', 'updated_at' => now()->subDays(20)])->saveQuietly();

    $this->actingAs($admin)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertDontSee($done->application_no);
});

test('an Admin Officer sees a finished application for 10 days by default', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = finishedApplication(createApplicationForStudent(createStudentUser($department)));

    expect(closedPageHtml($admin))->toContain($application->application_no);

    $this->travel(9)->days();
    expect(closedPageHtml($admin))->toContain($application->application_no);

    $this->travel(2)->days();
    expect(closedPageHtml($admin))->not->toContain($application->application_no);
});

test('the staff window follows the Super Admin setting', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = finishedApplication(createApplicationForStudent(createStudentUser($department)), daysAgo: 4);

    Setting::set(ClosedApplications::STAFF_DAYS_SETTING, '3');

    expect(closedPageHtml($admin))->not->toContain($application->application_no);
});

test('Keep visible only changes the window of the person who chose it', function () {
    $department = Department::factory()->create();
    $first = createAdminOfficer($department);
    $second = createAdminOfficer($department);
    $application = finishedApplication(createApplicationForStudent(createStudentUser($department)), daysAgo: 8);

    Livewire::actingAs($first)->test(Index::class)
        ->call('chooseKeepVisible', $application->ulid, ClosedVisibilityPeriod::Months2->value)
        ->call('saveKeepVisible')
        ->assertHasNoErrors();

    expect(ApplicationClosedVisibility::query()->where('application_id', $application->id)->pluck('user_id')->all())->toBe([$first->id]);

    $this->travel(5)->days();

    Livewire::actingAs($first)->test(Index::class)->assertSee($application->application_no);
    Livewire::actingAs($second)->test(Index::class)->assertDontSee($application->application_no);

    expect(Activity::query()->where('causer_id', $first->id)->where('subject_id', $application->id)->exists())->toBeTrue();
});

test('Keep visible counts from now and Default removes the personal choice', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = finishedApplication(createApplicationForStudent(createStudentUser($department)));

    $component = Livewire::actingAs($admin)->test(Index::class)
        ->call('chooseKeepVisible', $application->ulid, ClosedVisibilityPeriod::Days5->value)
        ->call('saveKeepVisible');

    expect(ApplicationClosedVisibility::query()->firstOrFail()->visible_until->isSameDay(now()->addDays(5)))->toBeTrue();

    $component->call('chooseKeepVisible', $application->ulid, ClosedVisibilityPeriod::Default->value)->call('saveKeepVisible');

    expect(ApplicationClosedVisibility::query()->count())->toBe(0);
});

test('Keep visible rejects a period outside the allowed values', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = finishedApplication(createApplicationForStudent(createStudentUser($department)));

    Livewire::actingAs($admin)->test(Index::class)
        ->call('chooseKeepVisible', $application->ulid, 'forever')
        ->assertHasErrors('period');

    expect(ApplicationClosedVisibility::query()->count())->toBe(0);
});

test('another department cannot change visibility of an application', function () {
    $application = finishedApplication(createApplicationForStudent(createStudentUser(Department::factory()->create())));
    $outsider = createAdminOfficer(Department::factory()->create());

    Livewire::actingAs($outsider)->test(Index::class)
        ->assertDontSee($application->application_no)
        ->call('chooseKeepVisible', $application->ulid, ClosedVisibilityPeriod::Days5->value)
        ->assertNotFound();

    expect(ApplicationClosedVisibility::query()->count())->toBe(0);
});

test('an open application cannot be given a visibility window', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = createApplicationForStudent(createStudentUser($department));

    Livewire::actingAs($admin)->test(Index::class)
        ->call('chooseKeepVisible', $application->ulid, ClosedVisibilityPeriod::Days5->value)
        ->assertForbidden();
});

test('the Archive lists older finished applications and supports search and filters', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $old = finishedApplication(createApplicationForStudent($student), ApplicationStatus::Rejected, daysAgo: 90);
    $old->update(['subject' => 'Hostel fee waiver']);
    $other = finishedApplication(createApplicationForStudent(createStudentUser($department)), ApplicationStatus::Resolved, daysAgo: 60);
    $open = numbered(createApplicationForStudent($student));

    Livewire::actingAs($admin)->test(Index::class, ['tab' => 'archive'])
        ->assertSee($old->application_no)
        ->assertSee($other->application_no)
        ->assertDontSee($open->application_no)
        ->set('search', 'Hostel')
        ->assertSee($old->application_no)
        ->assertDontSee($other->application_no)
        ->set('search', $student->student->registration_no)
        ->assertSee($old->application_no)
        ->assertDontSee($other->application_no)
        ->set('search', '')
        ->set('status', 'resolved')
        ->assertSee($other->application_no)
        ->assertDontSee($old->application_no)
        ->set('status', '')
        ->set('date_from', now()->subDays(70)->toDateString())
        ->assertSee($other->application_no)
        ->assertDontSee($old->application_no);

    $byName = Livewire::actingAs($admin)->test(Index::class, ['tab' => 'archive'])->set('search', $old->student->user->name);

    expect($byName->html())->toContain($old->application_no)->not->toContain($other->application_no);
    expect(Livewire::actingAs($admin)->test(Index::class, ['tab' => 'archive'])->instance()->archive->total())->toBe(2);
});

test('an HOD and a Dean only see applications forwarded to them', function () {
    $faculty = Faculty::factory()->create();
    $department = Department::factory()->create(['faculty_id' => $faculty->id]);
    $admin = createAdminOfficer($department);
    $hod = createHod($department);
    $dean = createDean($faculty);

    $toHod = finishedApplication(createApplicationForStudent(createStudentUser($department)));
    $toDean = finishedApplication(createApplicationForStudent(createStudentUser($department)));
    $unforwarded = finishedApplication(createApplicationForStudent(createStudentUser($department)));
    recordForward($toHod, ForwardTarget::Hod, $admin, to: $hod);
    recordForward($toDean, ForwardTarget::Dean, $admin, to: $dean);

    foreach (['recent', 'archive'] as $tab) {
        Livewire::actingAs($hod)->test(Index::class, ['tab' => $tab])
            ->assertSee($toHod->application_no)
            ->assertDontSee($toDean->application_no)
            ->assertDontSee($unforwarded->application_no);

        Livewire::actingAs($dean)->test(Index::class, ['tab' => $tab])
            ->assertSee($toDean->application_no)
            ->assertDontSee($toHod->application_no)
            ->assertDontSee($unforwarded->application_no);
    }

    Livewire::actingAs($hod)->test(Index::class)
        ->call('chooseKeepVisible', $unforwarded->ulid, ClosedVisibilityPeriod::Days5->value)
        ->assertNotFound();
});

test('the Closed route is for Admin Officer, HOD and Dean only', function () {
    $department = Department::factory()->create();

    $this->actingAs(createAdminOfficer($department))->get(route('admin.closed'))->assertOk()->assertSee('Recently closed');
    $this->actingAs(createHod($department))->get(route('hod.closed'))->assertOk();
    $this->actingAs(createDean())->get(route('dean.closed'))->assertOk();
    $this->actingAs(createStudentUser($department))->get(route('admin.closed'))->assertForbidden();
    $this->actingAs(createSuperAdmin())->get(route('admin.closed'))->assertForbidden();
});

test('the sidebar shows Closed to the Admin Officer, HOD and Dean but not the Super Admin', function () {
    $department = Department::factory()->create();

    foreach ([[createAdminOfficer($department), 'admin.dashboard'], [createHod($department), 'hod.dashboard'], [createDean(), 'dean.dashboard']] as [$user, $route]) {
        $this->actingAs($user)->get(route($route))->assertSeeHtml('data-test="sidebar-closed"');
    }

    $this->actingAs(createSuperAdmin())->get(route('super-admin.dashboard'))->assertDontSeeHtml('data-test="sidebar-closed"');
});

test('a student sees finished applications on the dashboard for 7 days but My applications keeps them', function () {
    $department = Department::factory()->create();
    $student = createStudentUser($department);
    $application = finishedApplication(createApplicationForStudent($student), ApplicationStatus::Resolved);
    $application->update(['resolution_note' => 'Fee adjusted.']);

    $this->actingAs($student)->get(route('student.dashboard'))
        ->assertSeeHtml('data-test="recently-closed"')
        ->assertSee($application->application_no)
        ->assertSee('View final message');

    $this->travel(8)->days();

    $this->actingAs($student)->get(route('student.dashboard'))
        ->assertDontSeeHtml('data-test="recently-closed"');

    $this->get(route('student.applications.index'))->assertOk()->assertSee($application->application_no);
});

test('a student never sees another student\'s finished application', function () {
    $department = Department::factory()->create();
    $other = finishedApplication(createApplicationForStudent(createStudentUser($department)));

    $html = $this->actingAs(createStudentUser($department))->get(route('student.dashboard'))->assertOk()->getContent();

    expect($html)->not->toContain($other->application_no);
});

test('Super Admin saves both visibility windows and they are validated', function () {
    $superAdmin = createSuperAdmin();

    Livewire::actingAs($superAdmin)->test(Edit::class)
        ->assertSet('closed_visible_days_staff', 10)
        ->assertSet('closed_visible_days_student', 7)
        ->set('closed_visible_days_staff', 0)
        ->call('save')
        ->assertHasErrors('closed_visible_days_staff')
        ->set('closed_visible_days_staff', 14)
        ->set('closed_visible_days_student', 3)
        ->call('save')
        ->assertHasNoErrors();

    expect(ClosedApplications::staffDays())->toBe(14)->and(ClosedApplications::studentDays())->toBe(3);
});
