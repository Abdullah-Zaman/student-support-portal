<?php

use App\Actions\Forwarding\ForwardApplication;
use App\Enums\ApplicationEventType;
use App\Enums\CorrespondenceEmailStatus;
use App\Enums\ForwardTarget;
use App\Livewire\Admin\Applications\Show as AdminShow;
use App\Livewire\Correspondence\Thread;
use App\Livewire\Reviewer\Applications\Show as ReviewerShow;
use App\Models\Application;
use App\Models\ApplicationEvent;
use App\Models\CorrespondenceMessage;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Office;
use App\Models\OfficeContact;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    Setting::set(ForwardApplication::REGISTRAR_EMAIL_SETTING, 'registrar@superior.edu.pk');
});

/**
 * A department with an Admin Officer (Gmail connected), HOD and Dean, an
 * Accounts office open to the HOD and Admin Officer with two contacts, and
 * an application the HOD and Dean may open.
 *
 * @return array{admin: User, hod: User, dean: User, application: Application, office: Office, ali: OfficeContact, sara: OfficeContact, baseline: int}
 */
function multiForwardSetup(): array
{
    $faculty = Faculty::factory()->create();
    $department = Department::factory()->create(['faculty_id' => $faculty->id]);
    $admin = createAdminOfficer($department);
    connectGmail($admin);
    $hod = createHod($department);
    $dean = createDean($faculty);
    $application = createApplicationInDepartment($department, createStudentUser($department));
    recordForward($application, ForwardTarget::Hod, $admin, 'Please advise.', $hod);
    recordForward($application, ForwardTarget::Dean, $admin, 'For approval.', $dean);
    $baseline = (int) CorrespondenceMessage::query()->max('id');

    $office = Office::factory()->create(['department_id' => $department->id, 'name' => 'Accounts', 'available_to_hod' => true]);
    $ali = OfficeContact::factory()->create(['office_id' => $office->id, 'name' => 'Ali Raza', 'designation' => 'Accountant', 'email' => 'ali@superior.edu.pk']);
    $sara = OfficeContact::factory()->create(['office_id' => $office->id, 'name' => 'Sara Khan', 'designation' => null, 'email' => 'sara@superior.edu.pk']);

    return compact('admin', 'hod', 'dean', 'application', 'office', 'ali', 'sara', 'baseline');
}

/**
 * The messages written by the forward under test (not the ones the setup
 * arranged).
 *
 * @param  array{baseline: int}  $s
 * @return Builder<CorrespondenceMessage>
 */
function newForwards(array $s): Builder
{
    return CorrespondenceMessage::query()->where('id', '>', $s['baseline']);
}

/**
 * The raw MIME messages sent through the faked Gmail API.
 *
 * @return array<int, string>
 */
function multiForwardEmails(): array
{
    return Http::recorded(fn (Request $request) => str_contains($request->url(), 'gmail.googleapis.com/upload'))
        ->map(fn (array $pair) => $pair[0]->body())
        ->values()
        ->all();
}

test('one forward to several recipients sends a single email with everyone in To', function () {
    fakeGmailApi();
    $s = multiForwardSetup();

    Livewire::actingAs($s['admin'])
        ->test(AdminShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['hod', 'dean', 'registrar', 'contact:'.$s['ali']->id])
        ->set('forward_note', 'Please look into this.')
        ->call('forward')
        ->assertHasNoErrors();

    $emails = multiForwardEmails();
    expect($emails)->toHaveCount(1);

    $toHeader = collect(preg_split('/\r?\n(?! )/', $emails[0]))->first(fn (string $line) => str_starts_with($line, 'To:'));
    expect($toHeader)->toContain($s['hod']->email)
        ->toContain($s['dean']->email)
        ->toContain('registrar@superior.edu.pk')
        ->toContain('ali@superior.edu.pk');

    $messages = newForwards($s)->orderBy('id')->get();
    expect($messages)->toHaveCount(4)
        ->and($messages->pluck('email_status')->unique()->all())->toBe([CorrespondenceEmailStatus::Sent])
        ->and($messages->pluck('forward_group')->unique())->toHaveCount(1)
        ->and($messages->pluck('forward_group')->first())->not->toBeNull();

    $events = ApplicationEvent::query()->where('event_type', ApplicationEventType::Forwarded)->get();
    expect($events)->toHaveCount(1)
        ->and($events->first()->to_value)->toBe('hod,dean,registrar,office');
});

test('a forward to several recipients is limited to ten', function () {
    fakeGmailApi();
    $s = multiForwardSetup();
    OfficeContact::factory()->count(8)->create(['office_id' => $s['office']->id]);
    $contactKeys = $s['office']->contacts()->pluck('id')->map(fn (int $id) => 'contact:'.$id)->all();
    expect($contactKeys)->toHaveCount(10);

    $component = Livewire::actingAs($s['admin'])
        ->test(AdminShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['hod', 'dean', ...array_slice($contactKeys, 0, 9)])
        ->set('forward_note', 'Too many.')
        ->call('forward')
        ->assertHasErrors(['forward_recipients']);

    expect(newForwards($s)->count())->toBe(0);

    $component
        ->set('forward_recipients', ['hod', 'dean', ...array_slice($contactKeys, 0, 8)])
        ->call('forward')
        ->assertHasNoErrors();

    expect(newForwards($s)->count())->toBe(10)
        ->and(multiForwardEmails())->toHaveCount(1);
});

test('at least one recipient is required', function () {
    $s = multiForwardSetup();

    Livewire::actingAs($s['admin'])
        ->test(AdminShow::class, ['application' => $s['application']])
        ->set('forward_recipients', [])
        ->set('forward_note', 'Nobody.')
        ->call('forward')
        ->assertHasErrors(['forward_recipients']);

    expect(newForwards($s)->count())->toBe(0);
});

test('duplicate recipients and duplicate email addresses are sent once', function () {
    fakeGmailApi();
    $s = multiForwardSetup();
    $sameAsHod = OfficeContact::factory()->create(['office_id' => $s['office']->id, 'email' => strtoupper($s['hod']->email)]);

    Livewire::actingAs($s['admin'])
        ->test(AdminShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['hod', 'hod', 'contact:'.$sameAsHod->id, 'contact:'.$s['ali']->id, 'contact:'.$s['ali']->id])
        ->set('forward_note', 'Once each.')
        ->call('forward')
        ->assertHasNoErrors();

    expect(newForwards($s)->count())->toBe(2)
        ->and(newForwards($s)->where('to_user_id', $s['hod']->id)->count())->toBe(1)
        ->and(newForwards($s)->where('office_contact_id', $s['ali']->id)->count())->toBe(1);

    $emails = multiForwardEmails();
    expect($emails)->toHaveCount(1)
        ->and(substr_count(strtolower($emails[0]), strtolower($s['hod']->email)))->toBe(1);
});

test('a recipient the role may not use rejects the whole forward', function () {
    fakeGmailApi();
    $s = multiForwardSetup();
    $hidden = Office::factory()->create(['department_id' => $s['office']->department_id, 'available_to_hod' => false]);
    $hiddenContact = OfficeContact::factory()->create(['office_id' => $hidden->id]);

    // The HOD may not forward to the HOD (themselves)...
    Livewire::actingAs($s['hod'])
        ->test(ReviewerShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['dean', 'hod'])
        ->set('forward_note', 'Tampered.')
        ->call('forward')
        ->assertForbidden();

    // ...nor to an office that is not switched on for them, nor to a made-up key.
    Livewire::actingAs($s['hod'])
        ->test(ReviewerShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['dean', 'contact:'.$s['ali']->id, 'contact:'.$hiddenContact->id])
        ->set('forward_note', 'Tampered.')
        ->call('forward')
        ->assertHasErrors(['forward_recipients']);

    Livewire::actingAs($s['hod'])
        ->test(ReviewerShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['dean', 'superadmin'])
        ->set('forward_note', 'Tampered.')
        ->call('forward')
        ->assertHasErrors(['forward_recipients.1']);

    expect(newForwards($s)->count())->toBe(0)
        ->and(ApplicationEvent::query()->where('event_type', ApplicationEventType::Forwarded)->count())->toBe(0)
        ->and(multiForwardEmails())->toBe([]);
});

test('each recipient keeps its own snapshot that later edits do not change', function () {
    fakeGmailApi();
    $s = multiForwardSetup();

    Livewire::actingAs($s['admin'])
        ->test(AdminShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['contact:'.$s['ali']->id, 'contact:'.$s['sara']->id])
        ->set('forward_note', 'Please check the fee.')
        ->call('forward')
        ->assertHasNoErrors();

    $s['ali']->update(['name' => 'Changed', 'email' => 'changed@superior.edu.pk']);
    $s['sara']->update(['designation' => 'Head']);
    $s['office']->update(['name' => 'Renamed']);

    $ali = newForwards($s)->where('office_contact_id', $s['ali']->id)->sole();
    $sara = newForwards($s)->where('office_contact_id', $s['sara']->id)->sole();

    expect($ali->to_name)->toBe('Ali Raza')
        ->and($ali->to_designation)->toBe('Accountant')
        ->and($ali->to_email)->toBe('ali@superior.edu.pk')
        ->and($ali->to_office_name)->toBe('Accounts')
        ->and($sara->to_name)->toBe('Sara Khan')
        ->and($sara->to_designation)->toBeNull()
        ->and($sara->to_email)->toBe('sara@superior.edu.pk')
        ->and($sara->forward_group)->toBe($ali->forward_group);
});

test('the Admin Officer sees one neutral line for a forward between others, never its content', function () {
    fakeGmailApi();
    $s = multiForwardSetup();
    connectGmail($s['hod']);

    Livewire::actingAs($s['hod'])
        ->test(ReviewerShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['dean', 'registrar', 'contact:'.$s['ali']->id])
        ->set('forward_note', 'HOD-GROUP-SECRET')
        ->call('forward')
        ->assertHasNoErrors();

    $lines = Livewire::actingAs($s['admin'])
        ->test(Thread::class, ['application' => $s['application']])
        ->assertDontSee('HOD-GROUP-SECRET')
        ->assertDontSee('ali@superior.edu.pk')
        ->instance()->forwardStatusLines;

    expect($lines)->toHaveCount(1)
        ->and($lines[0])->toStartWith('HOD forwarded this to the Dean, Registrar, Office on');

    Livewire::actingAs($s['dean'])
        ->test(Thread::class, ['application' => $s['application']])
        ->assertDontSee('forwarded this to the')
        ->assertDontSee('ali@superior.edu.pk');
});

test('the student sees the roles and office names a forward went to, never people, emails or notes', function () {
    fakeGmailApi();
    $s = multiForwardSetup();
    $hr = Office::factory()->create(['department_id' => $s['application']->department_id, 'name' => 'HR', 'available_to_hod' => true]);
    $hrContact = OfficeContact::factory()->create(['office_id' => $hr->id, 'name' => 'Nadia Hussain', 'email' => 'nadia@superior.edu.pk']);

    Livewire::actingAs($s['admin'])
        ->test(AdminShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['hod', 'registrar', 'contact:'.$s['ali']->id, 'contact:'.$s['sara']->id, 'contact:'.$hrContact->id])
        ->set('forward_note', 'STAFF-ONLY-NOTE')
        ->call('forward');

    $event = ApplicationEvent::query()->where('event_type', ApplicationEventType::Forwarded)->sole();

    expect($event->visible_to_student)->toBeTrue()
        ->and($event->timelineDescription())->toBe('Forwarded to HOD, Registrar, Accounts and HR.')
        ->and($event->timelineDescription(forStaff: true))->toBe('Forwarded to the HOD, Registrar and Office.');

    $this->actingAs($s['application']->student->user)
        ->get(route('student.applications.show', $s['application']))
        ->assertSee('Forwarded to HOD, Registrar, Accounts and HR.')
        ->assertDontSee('Ali Raza')
        ->assertDontSee('Sara Khan')
        ->assertDontSee('Nadia Hussain')
        ->assertDontSee('ali@superior.edu.pk')
        ->assertDontSee('nadia@superior.edu.pk')
        ->assertDontSee('STAFF-ONLY-NOTE');

    $this->actingAs(createSuperAdmin())
        ->get(route('super-admin.dashboard'))
        ->assertDontSee('STAFF-ONLY-NOTE')
        ->assertDontSee('ali@superior.edu.pk');
});

test('a forward whose email fails is shown as failed on every recipient and is retried as one email', function () {
    Http::preventStrayRequests();
    Http::fake([
        'gmail.googleapis.com/upload/*' => Http::sequence()
            ->push(['error' => ['message' => 'Invalid To header']], 400)
            ->push(['id' => 'gmail-message-2', 'threadId' => 'gmail-thread-2']),
    ]);
    $s = multiForwardSetup();

    Livewire::actingAs($s['admin'])
        ->test(AdminShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['hod', 'dean'])
        ->set('forward_note', 'Please review.')
        ->call('forward');

    $messages = newForwards($s)->orderBy('id')->get();
    expect($messages->pluck('email_status')->unique()->all())->toBe([CorrespondenceEmailStatus::Failed])
        ->and($messages->pluck('email_error')->unique()->all())->toBe(['Gmail refused the email (HTTP 400): Invalid To header'])
        ->and($messages->pluck('emailed_at')->filter())->toBeEmpty();

    Livewire::actingAs($s['admin'])
        ->test(Thread::class, ['application' => $s['application']])
        ->call('retryEmail', $messages->last()->id);

    expect(newForwards($s)->pluck('email_status')->unique()->all())->toBe([CorrespondenceEmailStatus::Sent])
        ->and(multiForwardEmails())->toHaveCount(2);
});

test('without a connected Gmail every recipient waits and nothing is sent', function () {
    Http::preventStrayRequests();
    $s = multiForwardSetup();
    $s['admin']->googleAccount->delete();

    Livewire::actingAs($s['admin']->fresh())
        ->test(AdminShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['hod', 'dean'])
        ->set('forward_note', 'Please review.')
        ->call('forward')
        ->assertHasNoErrors();

    expect(newForwards($s)->pluck('email_status')->unique()->all())->toBe([CorrespondenceEmailStatus::AwaitingGmail]);
});

test('sending the same forward twice does not repeat it', function () {
    fakeGmailApi();
    $s = multiForwardSetup();
    $recipients = [['target' => ForwardTarget::Hod], ['target' => ForwardTarget::Dean]];

    $action = app(ForwardApplication::class);
    $action->handleMany($s['application'], $s['admin'], $recipients, 'Once.', 'same-key');
    $action->handleMany($s['application'], $s['admin'], $recipients, 'Once.', 'same-key');

    expect(newForwards($s)->count())->toBe(2)
        ->and(multiForwardEmails())->toHaveCount(1)
        ->and(ApplicationEvent::query()->where('event_type', ApplicationEventType::Forwarded)->count())->toBe(1);
});

test('a forward to offices only still shows on the student timeline with just the office names', function () {
    fakeGmailApi();
    $s = multiForwardSetup();

    Livewire::actingAs($s['admin'])
        ->test(AdminShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['contact:'.$s['ali']->id])
        ->set('forward_note', 'OFFICE-ONLY-NOTE')
        ->call('forward');

    $this->actingAs($s['application']->student->user)
        ->get(route('student.applications.show', $s['application']))
        ->assertSee('Forwarded to Accounts.')
        ->assertDontSee('Ali Raza')
        ->assertDontSee('ali@superior.edu.pk')
        ->assertDontSee('OFFICE-ONLY-NOTE');
});
