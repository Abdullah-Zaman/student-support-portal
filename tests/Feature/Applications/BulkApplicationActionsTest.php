<?php

use App\Actions\Forwarding\ForwardApplication;
use App\Enums\ApplicationPriority;
use App\Enums\ApplicationStatus;
use App\Livewire\Admin\Applications\Index;
use App\Models\Application;
use App\Models\CorrespondenceMessage;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ApplicationStatusChanged;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    createRoles();
    Setting::set(ForwardApplication::REGISTRAR_EMAIL_SETTING, 'registrar@superior.edu.pk');
});

/**
 * @return array{admin: User, department: Department, applications: Collection<int, Application>}
 */
function bulkSetup(int $count = 3): array
{
    $department = Department::factory()->create(['faculty_id' => Faculty::factory()->create()->id]);
    $admin = createAdminOfficer($department);
    connectGmail($admin);
    createHod($department);

    $applications = collect(range(1, $count))->map(fn () => createApplicationInDepartment($department, createStudentUser($department)));

    return compact('admin', 'department', 'applications');
}

test('an Admin Officer changes the status of the selected applications and each change is audited', function () {
    $s = bulkSetup();

    Livewire::actingAs($s['admin'])->test(Index::class)
        ->call('selectPage')
        ->set('bulk_status', 'under_review')
        ->call('bulkChangeStatus')
        ->assertHasNoErrors()
        ->assertSet('selected', []);

    expect(Application::query()->withoutGlobalScopes()->where('status', ApplicationStatus::UnderReview)->count())->toBe(3)
        ->and(Activity::query()->where('description', 'bulk status change')->where('causer_id', $s['admin']->id)->count())->toBe(3);
});

test('bulk priority skips closed applications and counts them as failed', function () {
    $s = bulkSetup();
    $s['applications']->first()->update(['status' => ApplicationStatus::Closed]);

    Livewire::actingAs($s['admin'])->test(Index::class)
        ->call('selectPage')
        ->set('bulk_priority', 'urgent')
        ->call('bulkSetPriority');

    expect(Application::query()->withoutGlobalScopes()->where('priority', ApplicationPriority::Urgent)->count())->toBe(2)
        ->and(Activity::query()->where('description', 'bulk priority change')->count())->toBe(2);
});

test('bulk forward sends each application as its own thread and repeating it does nothing', function () {
    $s = bulkSetup();

    $component = Livewire::actingAs($s['admin'])->test(Index::class)
        ->call('selectPage')
        ->set('bulk_recipient', 'registrar')
        ->set('bulk_note', 'Please check.');

    $token = $component->get('submitToken');
    $component->call('bulkForward')->assertHasNoErrors();

    expect(CorrespondenceMessage::query()->where('type', 'forward')->count())->toBe(3)
        ->and(CorrespondenceMessage::query()->whereNotNull('forward_group')->count())->toBe(0)
        ->and(Activity::query()->where('description', 'bulk forward')->count())->toBe(3);

    $component->set('submitToken', $token)
        ->set('selected', $s['applications']->pluck('id')->map(fn ($id) => (string) $id)->all())
        ->set('bulk_recipient', 'registrar')
        ->call('bulkForward');

    expect(CorrespondenceMessage::query()->where('type', 'forward')->count())->toBe(3);
});

test('more than fifty applications are refused', function () {
    $s = bulkSetup(1);
    $ids = collect(range(1, 51))->map(fn ($id) => (string) $id)->all();

    Livewire::actingAs($s['admin'])->test(Index::class)
        ->set('selected', $ids)
        ->set('bulk_priority', 'high')
        ->call('bulkSetPriority');

    expect(Activity::query()->where('description', 'bulk priority change')->count())->toBe(0);
});

test('applications of another department are never touched by a bulk action', function () {
    $s = bulkSetup(1);
    $other = createApplicationInDepartment(Department::factory()->create(), createStudentUser());

    Livewire::actingAs($s['admin'])->test(Index::class)
        ->set('selected', [(string) $other->id])
        ->set('bulk_priority', 'urgent')
        ->call('bulkSetPriority');

    expect($other->fresh()->priority)->not->toBe(ApplicationPriority::Urgent);
});

test('the Super Admin has no bulk actions', function () {
    Livewire::actingAs(createSuperAdmin())->test(Index::class)
        ->assertDontSee('Select all on this page');
});

test('bulk status never sets resolved, closed or rejected', function (string $status) {
    $s = bulkSetup(2);

    Livewire::actingAs($s['admin'])->test(Index::class)
        ->call('selectPage')
        ->set('bulk_status', $status)
        ->call('bulkChangeStatus')
        ->assertHasErrors('bulk_status');

    expect(Application::query()->withoutGlobalScopes()->where('status', $status)->count())->toBe(0)
        ->and(Activity::query()->where('description', 'bulk status change')->count())->toBe(0);
})->with(['resolved', 'closed', 'rejected']);

test('bulk status notifies each student by bell and queued email', function () {
    Notification::fake();
    $s = bulkSetup(2);
    Application::query()->withoutGlobalScopes()->update(['status' => ApplicationStatus::Submitted]);

    Livewire::actingAs($s['admin'])->test(Index::class)
        ->call('selectPage')
        ->set('bulk_status', 'in_progress')
        ->call('bulkChangeStatus');

    foreach ($s['applications'] as $application) {
        Notification::assertSentTo($application->student->user, ApplicationStatusChanged::class);
    }
});
