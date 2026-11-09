<?php

use App\Actions\Support\CreateSupportRequest;
use App\Jobs\SendMailboxDraft;
use App\Livewire\Admin\Announcements\Index as AnnouncementsIndex;
use App\Livewire\Admin\Applications\Show as AdminApplicationShow;
use App\Livewire\Mailbox\Compose;
use App\Livewire\Student\Applications\Create as StudentApplicationCreate;
use App\Livewire\Support\Create as SupportCreate;
use App\Models\Announcement;
use App\Models\Application;
use App\Models\ApplicationCategory;
use App\Models\ApplicationMessage;
use App\Models\Department;
use App\Models\GoogleAccount;
use App\Models\SupportRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    Storage::fake('local');
});

test('repeating the same application submit creates only one application', function () {
    $student = createStudentUser();
    $category = ApplicationCategory::factory()->create(['department_id' => $student->department_id, 'is_active' => true]);

    $component = Livewire::actingAs($student)
        ->test(StudentApplicationCreate::class)
        ->set('category_id', (string) $category->id)
        ->set('subject', 'Wrong fee challan')
        ->set('body', 'The amount does not match.');

    $token = $component->get('submitToken');
    $component->call('submit')->assertHasNoErrors();

    $component->set('submitToken', $token)
        ->set('category_id', (string) $category->id)
        ->set('subject', 'Wrong fee challan')
        ->set('body', 'The amount does not match.')
        ->call('submit');

    expect(Application::query()->where('student_id', $student->student->id)->count())->toBe(1);
});

test('repeating the same admin message sends it only once, while a new message still goes out', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = createApplicationInDepartment($department, createStudentUser($department));

    $component = Livewire::actingAs($admin)
        ->test(AdminApplicationShow::class, ['application' => $application])
        ->set('message_body', 'Please bring your challan.');

    $token = $component->get('submitToken');
    $component->call('sendMessage');

    $component->set('submitToken', $token)
        ->set('message_body', 'Please bring your challan.')
        ->call('sendMessage');

    expect(ApplicationMessage::query()->where('application_id', $application->id)->count())->toBe(1);

    $component->set('message_body', 'A second, different message.')->call('sendMessage');

    expect(ApplicationMessage::query()->where('application_id', $application->id)->count())->toBe(2);
});

test('a repeated resolve is ignored instead of failing', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = createApplicationInDepartment($department, createStudentUser($department));

    $component = Livewire::actingAs($admin)
        ->test(AdminApplicationShow::class, ['application' => $application])
        ->set('resolution_note', 'Fixed with the accounts office.');

    $token = $component->get('submitToken');
    $component->call('resolve')->assertHasNoErrors();

    $component->set('submitToken', $token)
        ->set('resolution_note', 'Fixed with the accounts office.')
        ->call('resolve')
        ->assertOk();
});

test('a failed validation does not use up the submit token', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = createApplicationInDepartment($department, createStudentUser($department));

    $component = Livewire::actingAs($admin)
        ->test(AdminApplicationShow::class, ['application' => $application])
        ->set('message_body', '')
        ->call('sendMessage')
        ->assertHasErrors('message_body');

    $component->set('message_body', 'Now with text.')->call('sendMessage')->assertHasNoErrors();

    expect(ApplicationMessage::query()->where('application_id', $application->id)->count())->toBe(1);
});

test('repeating the same announcement save creates only one announcement', function () {
    $admin = createAdminOfficer(Department::factory()->create());

    $component = Livewire::actingAs($admin)
        ->test(AnnouncementsIndex::class)
        ->call('startCreate')
        ->set('title', 'Fee deadline')
        ->set('body', 'Pay before Friday.');

    $token = $component->get('submitToken');
    $component->call('save')->assertHasNoErrors();

    $component->call('startCreate')
        ->set('submitToken', $token)
        ->set('title', 'Fee deadline')
        ->set('body', 'Pay before Friday.')
        ->call('save');

    expect(Announcement::query()->where('title', 'Fee deadline')->count())->toBe(1);
});

test('repeating the same support request creates only one request', function () {
    $reporter = createAdminOfficer(Department::factory()->create());

    $component = Livewire::actingAs($reporter)
        ->test(SupportCreate::class)
        ->set('subject', 'Cannot sign in')
        ->set('message', 'My password is rejected.');

    $token = $component->get('submitToken');
    $component->call('save')->assertHasNoErrors();

    $component->set('submitToken', $token)
        ->set('subject', 'Cannot sign in')
        ->set('message', 'My password is rejected.')
        ->call('save');

    expect(SupportRequest::query()->where('reporter_id', $reporter->id)->count())->toBe(1);
});

test('a second request with the same token while the first is running is blocked', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = createApplicationInDepartment($department, createStudentUser($department));

    $component = Livewire::actingAs($admin)
        ->test(AdminApplicationShow::class, ['application' => $application])
        ->set('message_body', 'Sent once.');

    $running = Cache::lock('submitted:'.$admin->id.':'.$component->get('submitToken').':running', 30);
    expect($running->get())->toBeTrue();

    $component->call('sendMessage');

    expect(ApplicationMessage::query()->where('application_id', $application->id)->count())->toBe(0);

    $running->release();
    $component->call('sendMessage');

    expect(ApplicationMessage::query()->where('application_id', $application->id)->count())->toBe(1);
});

test('an action that throws releases its token so Retry works', function () {
    $reporter = createAdminOfficer(Department::factory()->create());

    $component = Livewire::actingAs($reporter)
        ->test(SupportCreate::class)
        ->set('subject', 'Cannot sign in')
        ->set('message', 'My password is rejected.');

    $failing = Mockery::mock(CreateSupportRequest::class);
    $failing->shouldReceive('handle')->once()->andThrow(new RuntimeException('Database went away'));
    app()->instance(CreateSupportRequest::class, $failing);

    expect(fn () => $component->call('save'))->toThrow(RuntimeException::class);
    expect(SupportRequest::query()->count())->toBe(0);

    app()->forgetInstance(CreateSupportRequest::class);

    $component->call('save')->assertHasNoErrors();

    expect(SupportRequest::query()->where('reporter_id', $reporter->id)->count())->toBe(1);
});

test('sending the same mailbox draft twice queues only one email', function () {
    Queue::fake();
    Http::preventStrayRequests();
    Http::fake([
        'gmail.googleapis.com/upload/gmail/v1/users/me/drafts*' => Http::response(['id' => 'd1']),
        'gmail.googleapis.com/gmail/v1/users/me/drafts/*' => Http::response(['id' => 'd1']),
    ]);
    config(['mail.always_to' => null, 'mail.students_to' => null]);

    $hod = createHod();
    $hod->forceFill(['mailbox_enabled' => true])->save();
    GoogleAccount::factory()->create([
        'user_id' => $hod->id,
        'google_email' => 'hod@superior.edu.pk',
        'scopes' => 'openid email profile '.GoogleAccount::GMAIL_MODIFY_SCOPE,
    ]);

    $component = Livewire::actingAs($hod->refresh())
        ->test(Compose::class)
        ->set('to', 'sara@example.test')
        ->set('subject', 'Hello')
        ->set('body', 'Meeting at ten.');

    $token = $component->get('submitToken');
    $component->call('send')->assertSet('pendingDraftId', 'd1');

    $component->call('undo')
        ->set('submitToken', $token)
        ->set('to', 'sara@example.test')
        ->set('subject', 'Hello')
        ->set('body', 'Meeting at ten.')
        ->call('send');

    Queue::assertPushed(SendMailboxDraft::class, 1);
});
