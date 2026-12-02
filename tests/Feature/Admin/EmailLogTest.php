<?php

use App\Enums\EmailLogStatus;
use App\Listeners\RecordEmailLog;
use App\Livewire\Admin\EmailLog\Index;
use App\Models\Application;
use App\Models\ApplicationCategory;
use App\Models\Department;
use App\Models\EmailLog;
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
