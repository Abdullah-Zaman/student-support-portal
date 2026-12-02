<?php

use App\Enums\ApplicationStatus;
use App\Enums\EmailLogStatus;
use App\Listeners\RecordEmailLog;
use App\Livewire\Admin\EmailLog\Index;
use App\Livewire\Admin\EmailLog\Show;
use App\Models\Application;
use App\Models\ApplicationCategory;
use App\Models\Department;
use App\Models\EmailLog;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    createRoles();
    $this->department = Department::factory()->create();
    $this->admin = createAdminOfficer($this->department);
});

function emailFor($student, array $attributes = []): EmailLog
{
    return EmailLog::factory()->create(['user_id' => $student->id, 'recipient_email' => $student->email, ...$attributes]);
}

function applicationOf($student, array $attributes = []): Application
{
    return Application::factory()->create([
        'student_id' => $student->student->id,
        'department_id' => $student->department_id,
        'category_id' => ApplicationCategory::factory()->create(['department_id' => $student->department_id])->id,
        ...$attributes,
    ]);
}

test('the log shows one row per student with the email counts and last email', function () {
    $student = createStudentUser($this->department);
    emailFor($student, ['created_at' => now()->subDays(2)]);
    emailFor($student, ['created_at' => now()->subDay()]);
    emailFor($student, ['created_at' => now()->subHours(3)]);
    EmailLog::factory()->failed()->create(['user_id' => $student->id, 'created_at' => now()->subHour()]);

    $component = Livewire::actingAs($this->admin)->test(Index::class)
        ->assertSee($student->name)
        ->assertSee($student->student->registration_no)
        ->assertSee('4 emails')
        ->assertSee('3 sent')
        ->assertSee('1 failed');

    expect($component->instance()->students())->toHaveCount(1)
        ->and((int) $component->instance()->students()->first()->queued_count)->toBe(0)
        ->and($component->instance()->students()->first()->last_email_at)->toContain(now()->subHour()->format('Y-m-d H'));
});

test('an Admin Officer sees only students of their own department and no hidden rows', function () {
    $mine = createStudentUser($this->department);
    $hiddenOnly = createStudentUser($this->department);
    $other = createStudentUser(Department::factory()->create());
    emailFor($mine);
    emailFor($mine, ['hidden_at' => now()]);
    emailFor($hiddenOnly, ['hidden_at' => now()]);
    emailFor($other);

    $component = Livewire::actingAs($this->admin)->test(Index::class)
        ->assertSee($mine->name)
        ->assertSee('1 email')
        ->assertDontSee($hiddenOnly->name)
        ->assertDontSee($other->name);

    expect($component->instance()->counts()['all'])->toBe(1);
});

test('the Super Admin sees every department and old hidden emails', function () {
    $mine = createStudentUser($this->department);
    $other = createStudentUser(Department::factory()->create());
    emailFor($mine);
    emailFor($mine, ['hidden_at' => now()]);
    emailFor($other);

    $superAdmin = createSuperAdmin();
    $this->actingAs($superAdmin)->get(route('super-admin.email-log'))->assertOk();

    Livewire::actingAs($superAdmin)->test(Index::class)
        ->assertSee($mine->name)
        ->assertSee($other->name)
        ->assertSee('2 emails');
});

test('search finds students by name or registration number', function () {
    $ayesha = createStudentUser($this->department);
    $ayesha->update(['name' => 'Ayesha Malik']);
    $bilal = createStudentUser($this->department);
    $bilal->update(['name' => 'Bilal Raza']);
    emailFor($ayesha);
    emailFor($bilal);

    Livewire::actingAs($this->admin)->test(Index::class)
        ->set('search', 'Ayesha')
        ->assertSee('Ayesha Malik')
        ->assertDontSee('Bilal Raza')
        ->set('search', $bilal->student->registration_no)
        ->assertSee('Bilal Raza')
        ->assertDontSee('Ayesha Malik');
});

test('the filter pills keep the students who have an email with that status and count students', function () {
    $sentOnly = createStudentUser($this->department);
    $mixed = createStudentUser($this->department);
    $queuedOnly = createStudentUser($this->department);
    emailFor($sentOnly);
    emailFor($mixed);
    EmailLog::factory()->failed()->create(['user_id' => $mixed->id]);
    EmailLog::factory()->queued()->create(['user_id' => $queuedOnly->id]);

    $component = Livewire::actingAs($this->admin)->test(Index::class);

    expect($component->instance()->studentCounts())->toBe(['all' => 3, 'sent' => 2, 'failed' => 1, 'queued' => 1])
        ->and($component->instance()->counts())->toBe(['all' => 4, 'sent' => 2, 'failed' => 1, 'queued' => 1]);

    $component->call('filterByStatus', 'failed')
        ->assertSee($mixed->name)
        ->assertSee('1 sent')
        ->assertDontSee($sentOnly->name)
        ->assertDontSee($queuedOnly->name)
        ->call('filterByStatus', 'queued')
        ->assertSee($queuedOnly->name)
        ->assertDontSee($mixed->name)
        ->call('filterByStatus', 'bogus')
        ->assertSet('status', '')
        ->assertSee($sentOnly->name)
        ->assertSee($mixed->name);
});

test('the student list is paginated 25 per page', function () {
    foreach (range(1, 27) as $number) {
        emailFor(createStudentUser($this->department), ['created_at' => now()->subMinutes($number)]);
    }

    $component = Livewire::actingAs($this->admin)->test(Index::class);

    expect($component->instance()->students())->toHaveCount(25)
        ->and($component->instance()->students()->total())->toBe(27);

    $component->call('gotoPage', 2);

    expect($component->instance()->students())->toHaveCount(2);
});

test('when a student moves department their emails follow them', function () {
    $newDepartment = Department::factory()->create();
    $newAdmin = createAdminOfficer($newDepartment);
    $student = createStudentUser($this->department);
    emailFor($student);

    Livewire::actingAs($this->admin)->test(Index::class)->assertSee($student->name);
    Livewire::actingAs($newAdmin)->test(Index::class)->assertDontSee($student->name);

    $student->update(['department_id' => $newDepartment->id]);

    Livewire::actingAs($this->admin)->test(Index::class)->assertDontSee($student->name);
    Livewire::actingAs($newAdmin)->test(Index::class)->assertSee($student->name);
});

test('Open leads to the student email page, not to the application', function () {
    $student = createStudentUser($this->department);
    $application = applicationOf($student);
    emailFor($student, ['application_id' => $application->id]);

    $detailUrl = route('admin.email-log.show', $student->student);

    Livewire::actingAs($this->admin)->test(Index::class)
        ->assertSeeHtml('href="'.$detailUrl.'"')
        ->assertDontSeeHtml(route('admin.applications.show', $application))
        ->assertDontSeeHtml(route('student.applications.show', $application));

    Livewire::actingAs(createSuperAdmin())->test(Index::class)
        ->assertSeeHtml('href="'.route('super-admin.email-log.show', $student->student).'"');
});

test('the student email page groups emails by application with status, result and retry info', function () {
    $student = createStudentUser($this->department);
    $application = applicationOf($student, ['application_no' => 'SE-2026-000007', 'subject' => 'Fee instalment request', 'status' => ApplicationStatus::InProgress]);
    $otherApplication = applicationOf($student, ['application_no' => 'SE-2026-000008', 'subject' => 'Attendance correction']);

    emailFor($student, ['application_id' => $application->id, 'subject' => 'Application SE-2026-000007 — Submitted', 'created_at' => now()->subDays(2)]);
    emailFor($student, ['application_id' => $application->id, 'subject' => 'Application SE-2026-000007 — Under Review', 'attempts' => 2, 'created_at' => now()->subDay()]);
    EmailLog::factory()->failed('The mail server refused our login.')->create(['user_id' => $student->id, 'application_id' => $application->id, 'subject' => 'Application SE-2026-000007 — Resolved', 'created_at' => now()->subHours(5)]);
    $queued = EmailLog::factory()->queued()->create(['user_id' => $student->id, 'application_id' => $otherApplication->id, 'subject' => 'Application SE-2026-000008 — Closed', 'job_uuid' => (string) Str::uuid(), 'attempts' => 2]);
    emailFor($student, ['subject' => 'Verify your email']);

    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => json_encode(['uuid' => $queued->job_uuid, 'displayName' => 'x']),
        'attempts' => 1,
        'reserved_at' => null,
        'available_at' => now()->addMinutes(5)->addSeconds(30)->timestamp,
        'created_at' => now()->timestamp,
    ]);

    $this->actingAs($this->admin)->get(route('admin.email-log.show', $student->student))
        ->assertOk()
        ->assertSeeInOrder(['SE-2026-000008', 'Closed'])
        ->assertSee('SE-2026-000007')
        ->assertSee('Fee instalment request')
        ->assertSee('Attendance correction')
        ->assertSee('Submitted')
        ->assertSee('Under Review')
        ->assertSee('Sent after a retry')
        ->assertSee('The mail server refused our login.')
        ->assertSee('Next retry in 5 minutes')
        ->assertSee('Other emails')
        ->assertSee('Verify your email');

    $stats = Livewire::actingAs($this->admin)->test(Show::class, ['student' => $student->student])->instance()->stats();

    expect($stats)->toBe(['total' => 5, 'sent' => 3, 'failed' => 1, 'queued' => 1, 'retried' => 1]);
});

test('the student email page is limited to the admin department and hides expired rows', function () {
    $mine = createStudentUser($this->department);
    $other = createStudentUser(Department::factory()->create());
    $mineStudent = $mine->student;
    $otherStudent = $other->student;
    $outsider = createStudentUser($this->department);
    $superAdmin = createSuperAdmin();
    emailFor($mine, ['subject' => 'Visible email']);
    emailFor($mine, ['subject' => 'Expired email', 'hidden_at' => now()]);
    emailFor($other, ['subject' => 'Other email']);

    $this->actingAs($this->admin)->get(route('admin.email-log.show', $otherStudent))->assertNotFound();
    $this->actingAs($outsider)->get(route('admin.email-log.show', $mineStudent))->assertForbidden();

    $this->actingAs($this->admin)->get(route('admin.email-log.show', $mineStudent))->assertOk()->assertSee('Visible email')->assertDontSee('Expired email');
    $this->actingAs($superAdmin)->get(route('super-admin.email-log.show', $mineStudent))->assertOk()->assertSee('Expired email');
    $this->actingAs($superAdmin)->get(route('super-admin.email-log.show', $otherStudent))->assertOk()->assertSee('Other email');
});

test('only the Super Admin can delete an email from the student page', function () {
    $student = createStudentUser($this->department);
    $studentModel = $student->student;
    $log = emailFor($student, ['subject' => 'Doomed email']);

    Livewire::actingAs($this->admin)->test(Show::class, ['student' => $studentModel])
        ->assertDontSee('Delete entry')
        ->call('delete', $log->id)
        ->assertForbidden();

    expect(EmailLog::query()->find($log->id))->not->toBeNull();

    Livewire::actingAs(createSuperAdmin())->test(Show::class, ['student' => $studentModel])
        ->assertSee('Delete entry')
        ->call('delete', $log->id)
        ->assertDontSee('Doomed email');

    expect(EmailLog::query()->find($log->id))->toBeNull();
});

test('a retried queue job reuses its log row and counts the attempt', function () {
    $student = createStudentUser($this->department);
    $email = (new Email)->from('office@example.test')->to($student->email)->subject('Application SE-2026-000001 — Closed')->text('Body');
    $job = new SyncJob(app(), json_encode(['uuid' => 'job-uuid-1', 'job' => 'x', 'displayName' => 'x']), 'sync', 'default');

    $listener = new RecordEmailLog;
    $listener->handleJobProcessing(new JobProcessing('sync', $job));
    $listener->handleSending(new MessageSending($email));
    $listener->handleSending(new MessageSending($email));

    $log = EmailLog::query()->sole();
    expect($log->attempts)->toBe(2)
        ->and($log->job_uuid)->toBe('job-uuid-1')
        ->and($log->status)->toBe(EmailLogStatus::Queued)
        ->and($log->emailedStatus())->toBe('Closed');
});
