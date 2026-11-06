<?php

use App\Enums\ForwardTarget;
use App\Jobs\SendMailboxDraft;
use App\Livewire\Mailbox\Compose;
use App\Livewire\Mailbox\Index;
use App\Livewire\Reviewer\Applications\Index as ReviewerIndex;
use App\Models\Department;
use App\Models\GoogleAccount;
use App\Models\User;
use App\Support\Gmail\MailboxClient;
use App\Support\Mailbox\MailboxAudit;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    createRoles();
    Livewire::flushState();
    config(['mail.always_to' => null, 'mail.students_to' => null]);
});

function auditHod(?Department $department = null): User
{
    $hod = createHod($department);
    $hod->forceFill(['mailbox_enabled' => true])->save();
    GoogleAccount::factory()->create([
        'user_id' => $hod->id,
        'google_email' => $hod->email,
        'scopes' => 'openid email profile '.GoogleAccount::GMAIL_MODIFY_SCOPE,
    ]);

    return $hod->refresh();
}

function auditB64(string $text): string
{
    return rtrim(strtr(base64_encode($text), '+/', '-_'), '=');
}

function fakeAuditThread(string $subject = 'Budget SECRET-SUBJECT', string $body = 'SECRET-BODY text'): void
{
    Http::preventStrayRequests();
    Http::fake([
        'gmail.googleapis.com/gmail/v1/users/me/threads/t1/*' => Http::response(['id' => 't1']),
        'gmail.googleapis.com/gmail/v1/users/me/threads/t1*' => Http::response(['id' => 't1', 'messages' => [[
            'id' => 'm1',
            'labelIds' => ['INBOX'],
            'internalDate' => (string) (now()->getTimestamp() * 1000),
            'payload' => [
                'mimeType' => 'text/plain',
                'headers' => [['name' => 'From', 'value' => 'Ali <secret.sender@example.test>'], ['name' => 'Subject', 'value' => $subject]],
                'body' => ['data' => auditB64($body)],
            ],
        ]]]),
        'gmail.googleapis.com/gmail/v1/users/me/messages/m1/modify' => Http::response([]),
        'gmail.googleapis.com/gmail/v1/users/me/drafts*' => Http::response(['id' => 'd1']),
    ]);
}

test('mailbox actions are audited with Gmail IDs only', function () {
    fakeAuditThread();
    $hod = auditHod();

    Livewire::actingAs($hod)->test(Index::class)
        ->call('openThread', 't1')
        ->call('setStar', 'm1', true)
        ->call('archiveThread')
        ->call('undoLast');

    $events = Activity::query()->where('log_name', 'mailbox')->pluck('description')->all();

    expect($events)->toContain('mailbox opened conversation', 'mailbox starred message', 'mailbox archived conversation', 'mailbox undid archive');

    $dump = Activity::query()->where('log_name', 'mailbox')->get()->toJson();

    expect($dump)->toContain('t1')->toContain('m1')
        ->not->toContain('SECRET-SUBJECT')->not->toContain('SECRET-BODY')->not->toContain('secret.sender')->not->toContain('example.test');

    expect(Activity::query()->where('log_name', 'mailbox')->get()->every(fn ($activity) => $activity->causer_id === $hod->id))->toBeTrue();
});

test('queuing, undoing and sending an email are audited without any content', function () {
    Queue::fake();
    Http::preventStrayRequests();
    Http::fake([
        'gmail.googleapis.com/upload/gmail/v1/users/me/drafts*' => Http::response(['id' => 'd1']),
        'gmail.googleapis.com/gmail/v1/users/me/drafts/send' => Http::response(['id' => 'sent1', 'threadId' => 't1']),
        'gmail.googleapis.com/gmail/v1/users/me/drafts*' => Http::response(['id' => 'd1']),
    ]);
    $hod = auditHod();

    Livewire::actingAs($hod)->test(Compose::class)
        ->set('to', 'sara.private@example.test')
        ->set('subject', 'PRIVATE-SUBJECT')
        ->set('body', 'PRIVATE-BODY')
        ->call('send')
        ->call('undo');

    (new SendMailboxDraft($hod->id, 'd1'))->handle(app(MailboxClient::class));

    $events = Activity::query()->where('log_name', 'mailbox')->pluck('description')->all();

    expect($events)->toContain('mailbox queued email', 'mailbox undid send', 'mailbox sent email');

    $dump = Activity::query()->where('log_name', 'mailbox')->get()->toJson();

    expect($dump)->not->toContain('PRIVATE')->not->toContain('sara.private')->not->toContain('example.test');
});

test('the audit helper drops anything that is not a plain Gmail id', function () {
    MailboxAudit::record(auditHod(), 'test', ['thread_id' => 'abc123', 'subject' => 'Hello <b>there</b>', 'to' => 'x@example.test', 'count' => 2]);

    $properties = Activity::query()->where('log_name', 'mailbox')->latest('id')->first()->properties->toArray();

    expect($properties)->toBe(['thread_id' => 'abc123', 'count' => 2]);
});

test('an email naming a visible application number gets a tag that opens Forwarded to me', function () {
    $department = Department::factory()->create();
    $hod = auditHod($department);
    $application = createApplicationForStudent(createStudentUser($department));
    $application->forceFill(['application_no' => 'SE-2026-000001'])->save();
    $other = createApplicationForStudent(createStudentUser());
    $other->forceFill(['application_no' => 'SE-2026-000002'])->save();
    fakeAuditThread("Re: {$application->application_no} and {$other->application_no} and SE-1999-000001");

    $component = Livewire::actingAs($hod)->test(Index::class)->call('openThread', 't1');

    $component->assertSeeHtml('data-test="mailbox-application-tag"')
        ->assertSee($application->application_no)
        ->assertSeeHtml(e(route('hod.applications.index', ['q' => $application->application_no])))
        ->assertDontSeeHtml(e(route('hod.applications.index', ['q' => $other->application_no])))
        ->assertDontSeeHtml('SE-1999-000001&');
});

test('an email without a known application number has no tag', function () {
    fakeAuditThread('Lunch on Friday');

    Livewire::actingAs(auditHod())->test(Index::class)->call('openThread', 't1')->assertDontSeeHtml('data-test="mailbox-application-tag"');
});

test('Forwarded to me filters by the application number from the link', function () {
    $department = Department::factory()->create();
    $hod = createHod($department);
    $admin = createAdminOfficer($department);
    $first = createApplicationForStudent(createStudentUser($department));
    $second = createApplicationForStudent(createStudentUser($department));
    $first->forceFill(['application_no' => 'SE-2026-000001'])->save();
    $second->forceFill(['application_no' => 'SE-2026-000002'])->save();
    recordForward($first, ForwardTarget::Hod, $admin, to: $hod);
    recordForward($second, ForwardTarget::Hod, $admin, to: $hod);

    Livewire::withQueryParams(['q' => $first->application_no])->actingAs($hod)->test(ReviewerIndex::class)
        ->assertSee($first->application_no)
        ->assertDontSee($second->application_no);

    Livewire::actingAs($hod)->test(ReviewerIndex::class)->set('search', '%')->assertDontSee($first->application_no);
});
