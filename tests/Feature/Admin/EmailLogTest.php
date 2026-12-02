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

test('the Super Admin sidebar links the email log', function () {
    $this->actingAs(createSuperAdmin())->get(route('super-admin.dashboard'))->assertSee('data-test="sidebar-email-log"', false);
    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee('data-test="sidebar-email-log"', false);
});

test('the hide command hides rows older than 90 days without deleting them', function () {
    $student = createStudentUser($this->department);
    $old = emailLogFor($student, ['subject' => 'Old email', 'created_at' => now()->subDays(91)]);
    $recent = emailLogFor($student, ['subject' => 'Recent email', 'created_at' => now()->subDays(89)]);

    $this->artisan('email-log:hide-old')->assertSuccessful();

    expect($old->refresh()->hidden_at)->not->toBeNull()
        ->and($recent->refresh()->hidden_at)->toBeNull();

    expect(Livewire::actingAs($this->admin)->test(Index::class)->instance()->counts()['all'])->toBe(1)
        ->and(Livewire::actingAs(createSuperAdmin())->test(Index::class)->instance()->counts()['all'])->toBe(2);
});

test('the hide command is scheduled daily', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'email-log:hide-old'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('30 3 * * *');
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
