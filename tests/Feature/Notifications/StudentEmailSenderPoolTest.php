<?php

use App\Jobs\DeliverStudentEmail;
use App\Models\Department;
use App\Models\StudentMailSender;
use App\Notifications\ApplicationClosed;
use App\Notifications\StudentEmailSendersExhausted;
use App\Support\Mail\StudentMailSenderPool;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['mail.student_mailer' => 'student_gmail']);
    createRoles();
    $this->department = Department::factory()->create();
    $this->student = createStudentUser($this->department);
    $this->admin = createAdminOfficer($this->department);
    $this->application = createApplicationInDepartment($this->department, $this->student);
});

function sendClosedEmail(): void
{
    test()->student->notify(new ApplicationClosed(test()->application));
}

test('the pool rotates to the least used account and stops at each daily limit', function () {
    $busy = StudentMailSender::factory()->for($this->department)->sentToday(5)->create();
    $idle = StudentMailSender::factory()->for($this->department)->create();
    $pool = new StudentMailSenderPool;

    expect($pool->reserve($this->department->id)->id)->toBe($idle->id);

    $full = StudentMailSender::factory()->for($this->department)->create(['daily_limit' => 2, 'sent_today' => 2, 'sent_on' => now()->toDateString()]);
    StudentMailSender::query()->whereKey([$busy->id, $idle->id])->delete();

    expect($pool->reserve($this->department->id))->toBeNull()
        ->and($full->fresh()->sent_today)->toBe(2);
});

test('the pool skips inactive, disconnected and other-department accounts, and last days counts reset', function () {
    StudentMailSender::factory()->for($this->department)->inactive()->create();
    StudentMailSender::factory()->for($this->department)->needsReconnect()->create();
    StudentMailSender::factory()->create();
    $yesterday = StudentMailSender::factory()->for($this->department)->create([
        'daily_limit' => 3, 'sent_today' => 3, 'sent_on' => now()->subDay()->toDateString(),
    ]);

    $picked = (new StudentMailSenderPool)->reserve($this->department->id);

    expect($picked->id)->toBe($yesterday->id)
        ->and($yesterday->fresh()->sent_today)->toBe(1)
        ->and($yesterday->fresh()->sent_on->isToday())->toBeTrue();
});

test('a student email is sent through a department sender account and counted', function () {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm1', 'threadId' => 't1'])]);
    $sender = StudentMailSender::factory()->for($this->department)->create();

    sendClosedEmail();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'gmail.googleapis.com')
        && str_contains($request->body(), 'From: ')
        && str_contains($request->body(), $sender->google_email)
        && ! str_contains($request->body(), 'X-Portal-Department')
        && ! str_contains($request->body(), 'Reply-To'));
    expect($sender->fresh()->sentTodayCount())->toBe(1);
});

test('student emails never fall back to the default mailer', function () {
    Http::fake();
    Mail::fake();
    Queue::fake([DeliverStudentEmail::class]);

    sendClosedEmail();

    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

test('an account Google says is full is skipped for the next account', function () {
    Http::fake(['gmail.googleapis.com/*' => Http::sequence()
        ->push(['error' => ['errors' => [['reason' => 'userRateLimitExceeded']]]], 429)
        ->push(['id' => 'm2', 'threadId' => 't2'])]);
    $first = StudentMailSender::factory()->for($this->department)->create();
    $second = StudentMailSender::factory()->for($this->department)->sentToday(1)->create();

    sendClosedEmail();

    expect($first->fresh()->remainingToday())->toBe(0)
        ->and($second->fresh()->sentTodayCount())->toBe(2);
});

test('with every sender exhausted the email waits for the reset and the admin gets one bell alert', function () {
    Queue::fake([DeliverStudentEmail::class]);
    Http::fake();
    StudentMailSender::factory()->for($this->department)->create(['daily_limit' => 1, 'sent_today' => 1, 'sent_on' => now()->toDateString()]);

    sendClosedEmail();
    sendClosedEmail();

    Queue::assertPushed(DeliverStudentEmail::class, 2);
    Queue::assertPushed(DeliverStudentEmail::class, fn (DeliverStudentEmail $job) => $job->delay->isSameDay(now()->addDay()));
    Http::assertNothingSent();

    $alerts = $this->admin->notifications()->where('type', StudentEmailSendersExhausted::class)->get();
    expect($alerts)->toHaveCount(1)
        ->and($alerts->first()->data['message'])->toContain('daily limit');
});

test('with no usable sender the email also waits and the admin is alerted', function () {
    Queue::fake([DeliverStudentEmail::class]);
    StudentMailSender::factory()->for($this->department)->inactive()->create();

    sendClosedEmail();

    Queue::assertPushed(DeliverStudentEmail::class);
    expect($this->admin->notifications()->first()->data['message'])->toContain('no sender account');
});

test('the waiting email is sent once an account is available', function () {
    Queue::fake([DeliverStudentEmail::class]);
    sendClosedEmail();
    $job = Queue::pushedJobs()[DeliverStudentEmail::class][0]['job'];

    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm3'])]);
    $sender = StudentMailSender::factory()->for($this->department)->create();

    app()->call([$job, 'handle']);

    Http::assertSentCount(1);
    expect($sender->fresh()->sentTodayCount())->toBe(1);
});

test('the pool picks any active sender when department is null', function () {
    $otherDepartment = Department::factory()->create();
    $sender = StudentMailSender::factory()->for($otherDepartment)->create();
    $pool = new StudentMailSenderPool;

    $picked = $pool->reserve(null);

    expect($picked)->not->toBeNull()
        ->and($picked->id)->toBe($sender->id);
});

test('the transport sends a system email without department header through any sender', function () {
    $otherDepartment = Department::factory()->create();
    Http::fake(['gmail.googleapis.com/*' => Http::response(['id' => 'm4', 'threadId' => 't4'])]);
    $sender = StudentMailSender::factory()->for($otherDepartment)->create();

    Mail::mailer('student_gmail')->raw('System alert', function ($message) {
        $message->to('admin@example.com')->subject('Alert');
    });

    Http::assertSent(fn ($request) => str_contains($request->url(), 'gmail.googleapis.com'));
    expect($sender->fresh()->sentTodayCount())->toBe(1);
});

test('a system email with no sender available is queued without admin bell alert', function () {
    Queue::fake([DeliverStudentEmail::class]);

    Mail::mailer('student_gmail')->raw('System alert', function ($message) {
        $message->to('admin@example.com')->subject('Alert');
    });

    Queue::assertPushed(DeliverStudentEmail::class, fn (DeliverStudentEmail $job) => $job->departmentId === null);
    expect($this->admin->notifications)->toBeEmpty();
});
