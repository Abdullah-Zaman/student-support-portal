<?php

use App\Enums\EmailLogStatus;
use App\Listeners\RecordEmailLog;
use App\Livewire\Admin\Applications\Show as ShowApplication;
use App\Livewire\Admin\EmailLog\Index;
use App\Models\Application;
use App\Models\ApplicationCategory;
use App\Models\Department;
use App\Models\EmailLog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SentMessage;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Jobs\SyncJob;
use Livewire\Livewire;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage as SymfonySentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    createRoles();
    $this->department = Department::factory()->create();
    $this->admin = createAdminOfficer($this->department);
});

function emailLogFor($student, array $attributes = []): EmailLog
{
    return EmailLog::factory()->create(['user_id' => $student->id, 'recipient_email' => $student->email, ...$attributes]);
}

test('only an Admin Officer can open the email log', function () {
    $this->actingAs($this->admin)->get(route('admin.email-log'))->assertOk()->assertSee('Email Log');
    $this->actingAs(createStudentUser($this->department))->get(route('admin.email-log'))->assertForbidden();
});

test('a guest is sent to the login page', function () {
    $this->get(route('admin.email-log'))->assertRedirect();
});

test('the log lists only emails to students of the admin\'s department, latest first', function () {
    $student = createStudentUser($this->department);
    $otherStudent = createStudentUser(Department::factory()->create());

    emailLogFor($student, ['subject' => 'Older email', 'created_at' => now()->subDay()]);
    emailLogFor($student, ['subject' => 'Newest email']);
    emailLogFor($otherStudent, ['subject' => 'Other department email']);

    Livewire::actingAs($this->admin)->test(Index::class)
        ->assertSeeInOrder(['Newest email', 'Older email'])
        ->assertDontSee('Other department email')
        ->assertSet('status', '');
});

test('search finds emails by student name or registration number', function () {
    $ayesha = createStudentUser($this->department);
    $ayesha->update(['name' => 'Ayesha Malik']);
    $bilal = createStudentUser($this->department);
    $bilal->update(['name' => 'Bilal Raza']);

    emailLogFor($ayesha, ['subject' => 'For Ayesha']);
    emailLogFor($bilal, ['subject' => 'For Bilal']);

    Livewire::actingAs($this->admin)->test(Index::class)
        ->set('search', 'Ayesha')
        ->assertSee('For Ayesha')
        ->assertDontSee('For Bilal')
        ->set('search', $bilal->student->registration_no)
        ->assertSee('For Bilal')
        ->assertDontSee('For Ayesha');
});

test('filter pills narrow the list and show the counts', function () {
    $student = createStudentUser($this->department);

    emailLogFor($student, ['subject' => 'Sent one']);
    emailLogFor($student, ['subject' => 'Sent two']);
    EmailLog::factory()->failed('SMTP 530')->create(['user_id' => $student->id, 'subject' => 'Failed one']);
    EmailLog::factory()->queued()->create(['user_id' => $student->id, 'subject' => 'Queued one']);

    $component = Livewire::actingAs($this->admin)->test(Index::class);

    expect($component->instance()->counts())->toBe(['all' => 4, 'sent' => 2, 'failed' => 1, 'queued' => 1]);

    $component->call('filterByStatus', 'failed')
        ->assertSee('Failed one')
        ->assertSee('SMTP 530')
        ->assertDontSee('Sent one')
        ->assertDontSee('Queued one')
        ->call('filterByStatus', 'queued')
        ->assertSee('Queued one')
        ->assertDontSee('Failed one')
        ->call('filterByStatus', 'bogus')
        ->assertSet('status', '')
        ->assertSee('Sent one');
});

test('the log is paginated 25 per page', function () {
    $student = createStudentUser($this->department);
    EmailLog::factory()->count(27)->sequence(fn ($sequence) => ['subject' => 'Email number '.$sequence->index, 'created_at' => now()->subMinutes(27 - $sequence->index)])
        ->create(['user_id' => $student->id]);

    $component = Livewire::actingAs($this->admin)->test(Index::class);

    expect($component->instance()->logs())->toHaveCount(25)
        ->and($component->instance()->logs()->total())->toBe(27);

    $component->assertSee('Email number 26')->call('gotoPage', 2);

    expect($component->instance()->logs()->pluck('subject')->all())->toBe(['Email number 1', 'Email number 0']);
});

test('a row links to its application when there is one', function () {
    $student = createStudentUser($this->department);
    $application = Application::factory()->create([
        'student_id' => $student->student->id,
        'department_id' => $this->department->id,
        'category_id' => ApplicationCategory::factory()->create(['department_id' => $this->department->id])->id,
    ]);

    emailLogFor($student, ['application_id' => $application->id, 'subject' => 'About your application']);

    Livewire::actingAs($this->admin)->test(Index::class)
        ->assertSeeHtml('href="'.route('admin.applications.show', $application).'"');
});

test('a sent email is logged with its recipient, subject and linked application', function () {
    $student = createStudentUser($this->department);
    $application = Application::factory()->create([
        'student_id' => $student->student->id,
        'department_id' => $this->department->id,
        'category_id' => ApplicationCategory::factory()->create(['department_id' => $this->department->id])->id,
        'application_no' => 'SE-2026-000123',
    ]);

    $email = (new Email)->from('office@example.test')->to(new Address(strtoupper($student->email)))
        ->subject('Update on SE-2026-000123')->text('Your application SE-2026-000123 was reviewed.');

    $listener = new RecordEmailLog;
    $listener->handleSending(new MessageSending($email));

    $log = EmailLog::query()->sole();
    expect($log->status)->toBe(EmailLogStatus::Queued)
        ->and($log->user_id)->toBe($student->id)
        ->and($log->application_id)->toBe($application->id)
        ->and($log->recipient_email)->toBe($student->email);

    $listener->handleSent(new MessageSent(new SentMessage(new SymfonySentMessage($email, Envelope::create($email)))));

    expect($log->refresh()->status)->toBe(EmailLogStatus::Sent)->and($log->sent_at)->not->toBeNull();
});

function emailLogJob(string $class): SyncJob
{
    return new SyncJob(app(), json_encode(['job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'displayName' => $class, 'data' => ['commandName' => $class]]), 'sync', 'default');
}

test('an email whose job fails for good is logged as failed with a safe reason', function () {
    $student = createStudentUser($this->department);
    $email = (new Email)->from('office@example.test')->to($student->email)->subject('Hello')->text('Body');

    $listener = new RecordEmailLog;
    $listener->handleSending(new MessageSending($email));
    $listener->handleJobFailed(new JobFailed('sync', emailLogJob(SendQueuedNotifications::class), new RuntimeException('535 Authentication failed: secret-token-123')));

    $log = EmailLog::query()->sole();
    expect($log->status)->toBe(EmailLogStatus::Failed)
        ->and($log->failure_reason)->toBe('The mail server refused our login.');
});

test('a failing job that is not an email job leaves the email log alone', function () {
    $student = createStudentUser($this->department);
    $email = (new Email)->from('office@example.test')->to($student->email)->subject('Hello')->text('Body');

    $listener = new RecordEmailLog;
    $listener->handleSending(new MessageSending($email));
    $listener->handleJobFailed(new JobFailed('sync', emailLogJob('App\\Jobs\\SomethingElse'), new RuntimeException('boom')));

    expect(EmailLog::query()->sole()->status)->toBe(EmailLogStatus::Queued);
});

test('a retried send leaves one row', function () {
    $student = createStudentUser($this->department);
    $email = (new Email)->from('office@example.test')->to($student->email)->subject('Hello')->text('Body');

    $listener = new RecordEmailLog;
    $listener->handleSending(new MessageSending($email));
    $listener->handleSending(new MessageSending($email));

    expect(EmailLog::query()->count())->toBe(1);
});

test('the Super Admin sees every department\'s emails, including old hidden ones, and can open the page', function () {
    $superAdmin = createSuperAdmin();
    $otherDepartment = Department::factory()->create();

    emailLogFor(createStudentUser($this->department), ['subject' => 'Department A email']);
    emailLogFor(createStudentUser($otherDepartment), ['subject' => 'Department B email']);
    emailLogFor(createStudentUser($this->department), ['subject' => 'Old hidden email', 'hidden_at' => now()]);
    EmailLog::factory()->create(['user_id' => null, 'subject' => 'Registrar email', 'recipient_email' => 'registrar@example.test']);

    $this->actingAs($superAdmin)->get(route('super-admin.email-log'))->assertOk()->assertSee('Email Log');

    $component = Livewire::actingAs($superAdmin)->test(Index::class)
        ->assertSee('Department A email')
        ->assertSee('Department B email')
        ->assertSee('Old hidden email')
        ->assertSee('Registrar email');

    expect($component->instance()->counts()['all'])->toBe(4);
});

test('the Super Admin sidebar links the email log', function () {
    $this->actingAs(createSuperAdmin())->get(route('super-admin.dashboard'))->assertSee('data-test="sidebar-email-log"', false);
    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee('data-test="sidebar-email-log"', false);
});

test('an Admin Officer never sees other departments or hidden rows and cannot delete', function () {
    $student = createStudentUser($this->department);
    $log = emailLogFor($student, ['subject' => 'Visible email']);
    emailLogFor($student, ['subject' => 'Hidden email', 'hidden_at' => now()]);
    emailLogFor(createStudentUser(Department::factory()->create()), ['subject' => 'Other department email']);

    $component = Livewire::actingAs($this->admin)->test(Index::class)
        ->assertSee('Visible email')
        ->assertDontSee('Hidden email')
        ->assertDontSee('Other department email')
        ->assertDontSee('Delete entry');

    expect($component->instance()->counts()['all'])->toBe(1);

    $component->call('delete', $log->id)->assertForbidden();
    expect(EmailLog::query()->count())->toBe(3);
});

test('the Super Admin can delete an entry from any department after confirming', function () {
    $log = emailLogFor(createStudentUser(Department::factory()->create()), ['subject' => 'Doomed email']);

    Livewire::actingAs(createSuperAdmin())->test(Index::class)
        ->assertSee('Delete entry')
        ->call('delete', $log->id)
        ->assertDontSee('Doomed email');

    expect(EmailLog::query()->find($log->id))->toBeNull();
});

test('the hide command hides rows older than 90 days without deleting them', function () {
    $student = createStudentUser($this->department);
    $old = emailLogFor($student, ['subject' => 'Old email', 'created_at' => now()->subDays(91)]);
    $recent = emailLogFor($student, ['subject' => 'Recent email', 'created_at' => now()->subDays(89)]);

    $this->artisan('email-log:hide-old')->assertSuccessful();

    expect($old->refresh()->hidden_at)->not->toBeNull()
        ->and($recent->refresh()->hidden_at)->toBeNull();

    Livewire::actingAs($this->admin)->test(Index::class)->assertSee('Recent email')->assertDontSee('Old email');
    Livewire::actingAs(createSuperAdmin())->test(Index::class)->assertSee('Recent email')->assertSee('Old email');
});

test('the hide command is scheduled daily', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'email-log:hide-old'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('30 3 * * *');
});

test('when a student moves department their emails follow them', function () {
    $newDepartment = Department::factory()->create();
    $newAdmin = createAdminOfficer($newDepartment);
    $student = createStudentUser($this->department);
    emailLogFor($student, ['subject' => 'Moving student email']);

    Livewire::actingAs($this->admin)->test(Index::class)->assertSee('Moving student email');
    Livewire::actingAs($newAdmin)->test(Index::class)->assertDontSee('Moving student email');

    $student->update(['department_id' => $newDepartment->id]);

    Livewire::actingAs($this->admin)->test(Index::class)->assertDontSee('Moving student email');
    Livewire::actingAs($newAdmin)->test(Index::class)->assertSee('Moving student email');
});

test('an Admin Officer gets an Open button to the application, the Super Admin does not', function () {
    $student = createStudentUser($this->department);
    $application = Application::factory()->create([
        'student_id' => $student->student->id,
        'department_id' => $this->department->id,
        'category_id' => ApplicationCategory::factory()->create(['department_id' => $this->department->id])->id,
    ]);
    emailLogFor($student, ['application_id' => $application->id]);
    emailLogFor($student);

    $url = route('admin.applications.show', $application);

    Livewire::actingAs($this->admin)->test(Index::class)
        ->assertSeeHtml('href="'.$url.'"')
        ->assertSeeText('Open');

    Livewire::actingAs(createSuperAdmin())->test(Index::class)
        ->assertDontSeeHtml('href="'.$url.'"')
        ->assertDontSeeText('Open');
});

test('the application page lists its emails in an Email History panel', function () {
    $student = createStudentUser($this->department);
    $application = Application::factory()->create([
        'student_id' => $student->student->id,
        'department_id' => $this->department->id,
        'category_id' => ApplicationCategory::factory()->create(['department_id' => $this->department->id])->id,
    ]);
    $otherApplication = Application::factory()->create([
        'student_id' => $student->student->id,
        'department_id' => $this->department->id,
        'category_id' => $application->category_id,
    ]);

    emailLogFor($student, ['application_id' => $application->id, 'subject' => 'Application X — Resolved']);
    EmailLog::factory()->failed('x')->create(['user_id' => $student->id, 'application_id' => $application->id, 'subject' => 'Application X — Failed one']);
    EmailLog::factory()->queued()->create(['user_id' => $student->id, 'application_id' => $application->id, 'subject' => 'Application X — Queued one']);
    emailLogFor($student, ['application_id' => $application->id, 'subject' => 'Hidden one', 'hidden_at' => now()]);
    emailLogFor($student, ['application_id' => $otherApplication->id, 'subject' => 'Belongs elsewhere']);

    Livewire::actingAs($this->admin)->test(ShowApplication::class, ['application' => $application])
        ->assertSee('Email History')
        ->assertSee('Application X — Resolved')
        ->assertSee('Application X — Failed one')
        ->assertSee('Application X — Queued one')
        ->assertDontSee('Hidden one')
        ->assertDontSee('Belongs elsewhere')
        ->assertDontSee('No emails sent yet');
});

test('the Email History panel says so when no email was sent', function () {
    $student = createStudentUser($this->department);
    $application = Application::factory()->create([
        'student_id' => $student->student->id,
        'department_id' => $this->department->id,
        'category_id' => ApplicationCategory::factory()->create(['department_id' => $this->department->id])->id,
    ]);

    Livewire::actingAs($this->admin)->test(ShowApplication::class, ['application' => $application])
        ->assertSee('No emails sent yet');
});

test('the Open button leads to the admin application page, not the student one', function () {
    $student = createStudentUser($this->department);
    $application = Application::factory()->create([
        'student_id' => $student->student->id,
        'department_id' => $this->department->id,
        'category_id' => ApplicationCategory::factory()->create(['department_id' => $this->department->id])->id,
    ]);
    emailLogFor($student, ['application_id' => $application->id, 'subject' => 'Application mail']);

    $adminUrl = route('admin.applications.show', $application);
    $studentUrl = route('student.applications.show', $application);

    expect($adminUrl)->toContain('/admin/applications/')->and($adminUrl)->not->toBe($studentUrl);

    Livewire::actingAs($this->admin)->test(Index::class)
        ->assertSeeHtml('<a href="'.$adminUrl.'" wire:navigate')
        ->assertDontSeeHtml($studentUrl);

    $this->actingAs($this->admin)->get($adminUrl)->assertOk()->assertSee('Email History')->assertSee('Application mail');
});
