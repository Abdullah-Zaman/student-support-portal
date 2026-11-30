<?php

use App\Actions\Correspondence\ReplyToMessage;
use App\Actions\Forwarding\ForwardApplication;
use App\Actions\Google\SyncGmailReplies;
use App\Enums\CorrespondenceEmailStatus;
use App\Enums\CorrespondenceParty;
use App\Enums\CorrespondenceType;
use App\Enums\ForwardTarget;
use App\Jobs\SyncGmailRepliesForAccount;
use App\Livewire\Correspondence\Thread;
use App\Models\Application;
use App\Models\CorrespondenceAttachment;
use App\Models\CorrespondenceMessage;
use App\Models\Department;
use App\Models\GoogleAccount;
use App\Models\Office;
use App\Models\OfficeContact;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\CorrespondenceReplyImported;
use App\Support\Gmail\GmailMessageParser;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    createRoles();
});

function base64Url(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * A Gmail API message resource (format=full).
 *
 * @param  array{subject?: string, message_id?: string, cc?: string, portal?: string, html?: string, attachments?: array<int, array{name: string, attachmentId: string}>}  $extra
 * @return array<string, mixed>
 */
function gmailMessage(string $id, string $threadId, string $from, string $to, string $body, array $extra = []): array
{
    $headers = [
        ['name' => 'From', 'value' => $from],
        ['name' => 'To', 'value' => $to],
        ['name' => 'Subject', 'value' => $extra['subject'] ?? 'Re: Fee issue'],
        ['name' => 'Message-ID', 'value' => '<'.($extra['message_id'] ?? $id.'@mail.test').'>'],
        ['name' => 'Date', 'value' => ($extra['date'] ?? now()->subHour())->toRfc2822String()],
    ];

    if (isset($extra['cc'])) {
        $headers[] = ['name' => 'Cc', 'value' => $extra['cc']];
    }

    if (isset($extra['portal'])) {
        $headers[] = ['name' => 'X-Portal-Message', 'value' => $extra['portal']];
    }

    $parts = [[
        'partId' => '0',
        'mimeType' => isset($extra['html']) ? 'text/html' : 'text/plain',
        'filename' => '',
        'body' => ['data' => base64Url($extra['html'] ?? $extra['body'] ?? $body), 'size' => strlen($body)],
    ]];

    foreach ($extra['attachments'] ?? [] as $index => $attachment) {
        $parts[] = [
            'partId' => (string) ($index + 1),
            'mimeType' => 'application/pdf',
            'filename' => $attachment['name'],
            'body' => ['attachmentId' => $attachment['attachmentId'], 'size' => 1234],
        ];
    }

    return [
        'id' => $id,
        'threadId' => $threadId,
        'internalDate' => (string) ($extra['date'] ?? now()->subHour())->getTimestampMs(),
        'payload' => ['mimeType' => 'multipart/mixed', 'headers' => $headers, 'parts' => $parts],
    ];
}

/**
 * Fake Google's token endpoint and a read-only Gmail mailbox: its threads
 * (id => ['historyId' => …, 'messages' => […]]), a search callback (the
 * Gmail query => matching message ids and thread ids) and attachment bytes.
 *
 * @param  array<string, array{historyId: string, messages: array<int, array<string, mixed>>}>  $threads
 * @param  (Closure(string): array<int, array{id: string, threadId: string}>)|null  $search
 * @param  array<string, string>  $attachments
 */
function fakeMailbox(array $threads = [], ?Closure $search = null, array $attachments = []): void
{
    $messages = collect($threads)->flatMap(fn (array $thread) => $thread['messages'])->keyBy('id');

    Http::swap(new HttpFactory);
    Http::preventStrayRequests();
    Http::fake(function (Request $request) use ($threads, $search, $attachments, $messages) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        if (str_contains($request->url(), 'oauth2.googleapis.com/token')) {
            return Http::response(['access_token' => 'ya29.refreshed', 'expires_in' => 3599]);
        }

        if ($path === '/gmail/v1/users/me/messages') {
            return Http::response(['messages' => $search !== null ? $search((string) $query['q']) : []]);
        }

        if (preg_match('#/threads/([^/]+)$#', $path, $match)) {
            $thread = $threads[$match[1]] ?? null;

            if ($thread === null) {
                return Http::response([], 404);
            }

            return Http::response(($query['format'] ?? '') === 'minimal'
                ? ['id' => $match[1], 'historyId' => $thread['historyId']]
                : ['id' => $match[1], 'historyId' => $thread['historyId'], 'messages' => $thread['messages']]);
        }

        if (preg_match('#/messages/([^/]+)/attachments/([^/]+)$#', $path, $match)) {
            return isset($attachments[$match[2]])
                ? Http::response(['data' => base64Url($attachments[$match[2]]), 'size' => strlen($attachments[$match[2]])])
                : Http::response([], 404);
        }

        if (preg_match('#/messages/([^/]+)$#', $path, $match)) {
            $message = $messages->get($match[1]);

            return $message !== null ? Http::response($message) : Http::response([], 404);
        }

        return Http::response([], 404);
    });
}

/**
 * An Admin Officer (with a Gmail that can read replies) who forwarded an
 * application to the HOD by email; Gmail thread "thread-1" is the Admin
 * Officer's own thread of that email.
 *
 * @return array{admin: User, hod: User, other: User, application: Application, forward: CorrespondenceMessage, account: GoogleAccount}
 */
function replyChain(): array
{
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $other = createAdminOfficer($department);
    $hod = createHod($department);
    $application = createApplicationInDepartment($department, createStudentUser($department));
    $application->update(['application_no' => 'SE-2026-000001']);
    $forward = recordForward($application, ForwardTarget::Hod, $admin, 'Please advise.', $hod);
    $forward->update([
        'email_status' => CorrespondenceEmailStatus::Sent,
        'gmail_thread_id' => 'thread-1',
        'gmail_message_id' => 'sent-1',
    ]);

    return ['admin' => $admin, 'hod' => $hod, 'other' => $other, 'application' => $application, 'forward' => $forward, 'account' => connectGmail($admin)];
}

/**
 * The HOD's reply to the forward, as it sits in the Admin Officer's thread
 * next to the portal's own email.
 *
 * @param  array<string, mixed>  $extra
 * @return array<string, array{historyId: string, messages: array<int, array<string, mixed>>}>
 */
function threadWithHodReply(array $chain, array $extra = []): array
{
    return ['thread-1' => ['historyId' => '100', 'messages' => [
        gmailMessage('sent-1', 'thread-1', $chain['admin']->email, $chain['hod']->email, 'Please advise.', ['portal' => (string) $chain['forward']->id, 'message_id' => $chain['forward']->rfc_message_id]),
        gmailMessage('hod-reply-1', 'thread-1', $chain['hod']->email, $chain['admin']->email, 'Please see the attached note.', [
            'cc' => 'someone@outside.test',
            'message_id' => 'hod-reply-1@mail.test',
            ...$extra,
        ]),
    ]]];
}

test('a reply in a thread of a portal email is imported with its details and the staff member is notified', function () {
    Notification::fake();
    $chain = replyChain();
    fakeMailbox(threadWithHodReply($chain, ['attachments' => [['name' => 'note.pdf', 'attachmentId' => 'att-1']]]));

    $result = app(SyncGmailReplies::class)->handle($chain['account']);

    expect($result)->toMatchArray(['status' => 'ok', 'imported' => 1, 'duplicates' => 1, 'threads' => 1]);

    $message = CorrespondenceMessage::query()->where('is_imported', true)->sole();
    expect($message->type)->toBe(CorrespondenceType::ImportedEmail)
        ->and($message->application_id)->toBe($chain['application']->id)
        ->and($message->from_party)->toBe(CorrespondenceParty::Hod)
        ->and($message->to_party)->toBe(CorrespondenceParty::AdminOfficer)
        ->and($message->from_user_id)->toBe($chain['hod']->id)
        ->and($message->to_user_id)->toBe($chain['admin']->id)
        ->and($message->from_email)->toBe(strtolower($chain['hod']->email))
        ->and($message->cc_emails)->toBe(['someone@outside.test'])
        ->and($message->body)->toBe('Please see the attached note.')
        ->and($message->rfc_message_id)->toBe('hod-reply-1@mail.test')
        ->and($message->conversation_id)->toBe($chain['forward']->conversation_id)
        ->and($message->participants()->pluck('users.id')->sort()->values()->all())->toBe(collect([$chain['admin']->id, $chain['hod']->id])->sort()->values()->all());

    $attachment = CorrespondenceAttachment::query()->sole();
    expect($attachment->original_name)->toBe('note.pdf')
        ->and($attachment->file_path)->toBeNull()
        ->and($attachment->correspondence_message_id)->toBe($message->id);

    Notification::assertSentTo($chain['admin'], CorrespondenceReplyImported::class);
    Notification::assertNotSentTo($chain['hod'], CorrespondenceReplyImported::class);
    expect($chain['account']->fresh()->inbox_synced_at)->not->toBeNull();
});

test('an email is never imported twice, not even from another mailbox or after a repeated sync', function () {
    Notification::fake();
    $chain = replyChain();
    $hodAccount = connectGmail($chain['hod']);
    $adminMailbox = threadWithHodReply($chain);
    fakeMailbox($adminMailbox);

    $sync = app(SyncGmailReplies::class);
    $sync->handle($chain['account']);
    $chain['account']->refresh();

    // The same thread again, changed in Gmail: the reply is a duplicate.
    $adminMailbox['thread-1']['historyId'] = '101';
    fakeMailbox($adminMailbox);
    $again = $sync->handle($chain['account']);

    expect($again['imported'])->toBe(0)
        ->and($again['duplicates'])->toBe(2);

    // The HOD's own mailbox holds the same email under another Gmail id.
    fakeMailbox(
        ['hod-thread' => ['historyId' => '7', 'messages' => [
            gmailMessage('hod-copy-1', 'hod-thread', $chain['hod']->email, $chain['admin']->email, 'Please see the attached note.', [
                'subject' => 'Re: Fee issue ('.$chain['application']->application_no.')',
                'message_id' => 'hod-reply-1@mail.test',
            ]),
        ]]],
        fn (string $query) => [['id' => 'hod-copy-1', 'threadId' => 'hod-thread']],
    );
    $hodResult = $sync->handle($hodAccount);

    expect($hodResult['imported'])->toBe(0)
        ->and(CorrespondenceMessage::query()->where('is_imported', true)->count())->toBe(1)
        ->and(DB::table('correspondence_message_participants')->where('user_id', $chain['hod']->id)->value('gmail_message_id'))->toBe('hod-copy-1');
});

test('an email the portal sent itself is not imported as a reply', function () {
    $chain = replyChain();
    fakeMailbox(['thread-1' => ['historyId' => '100', 'messages' => [
        gmailMessage('sent-1', 'thread-1', $chain['admin']->email, $chain['hod']->email, 'Please advise.', ['portal' => (string) $chain['forward']->id, 'message_id' => 'rewritten-by-gmail@mail.test']),
    ]]]);

    $result = app(SyncGmailReplies::class)->handle($chain['account']);

    expect($result['imported'])->toBe(0)
        ->and(CorrespondenceMessage::query()->where('is_imported', true)->exists())->toBeFalse();
});

test('an imported email is readable only by the staff who were on it, never by other staff, students or the Super Admin', function () {
    Notification::fake();
    $chain = replyChain();
    fakeMailbox(threadWithHodReply($chain, ['attachments' => [['name' => 'note.pdf', 'attachmentId' => 'att-1']]]));
    app(SyncGmailReplies::class)->handle($chain['account']);

    $message = CorrespondenceMessage::query()->where('is_imported', true)->sole();
    $attachment = CorrespondenceAttachment::query()->sole();
    $student = $chain['application']->student->user;
    $superAdmin = createSuperAdmin();

    foreach ([$chain['admin'], $chain['hod']] as $participant) {
        expect(CorrespondenceMessage::query()->visibleTo($participant)->whereKey($message->id)->exists())->toBeTrue()
            ->and($participant->can('view', $attachment))->toBeTrue();
    }

    // Same department, same conversation, but not on the email.
    foreach ([$chain['other'], $superAdmin, $student] as $outsider) {
        expect(CorrespondenceMessage::query()->visibleTo($outsider)->whereKey($message->id)->exists())->toBeFalse()
            ->and($outsider->can('view', $attachment))->toBeFalse();
    }

    Livewire::actingAs($chain['other'])
        ->test(Thread::class, ['application' => $chain['application']])
        ->assertDontSee('Please advise.')
        ->assertDontSee('Please see the attached note.')
        ->assertDontSee('someone@outside.test');

    Livewire::actingAs($chain['admin'])
        ->test(Thread::class, ['application' => $chain['application']])
        ->assertSee('Please see the attached note.')
        ->assertSee('note.pdf')
        ->assertSee('someone@outside.test');

    $this->actingAs($chain['other'])->get(route('correspondence.attachments.show', $attachment))->assertForbidden();
    $this->actingAs($student)->get(route('correspondence.attachments.show', $attachment))->assertForbidden();
    $this->actingAs($superAdmin)->get(route('correspondence.attachments.show', $attachment))->assertForbidden();
});

test('an attachment of an imported email is downloaded on demand from the viewer\'s own mailbox', function () {
    Notification::fake();
    $chain = replyChain();
    fakeMailbox(
        threadWithHodReply($chain, ['attachments' => [['name' => 'note.pdf', 'attachmentId' => 'att-1']]]),
        attachments: ['att-1' => 'PDF-BYTES'],
    );
    app(SyncGmailReplies::class)->handle($chain['account']);
    $attachment = CorrespondenceAttachment::query()->sole();

    $response = $this->actingAs($chain['admin'])->get(route('correspondence.attachments.show', $attachment));
    $response->assertOk()->assertDownload('note.pdf');
    expect($response->streamedContent())->toBe('PDF-BYTES');

    // The HOD may read the email but has no mailbox copy to fetch it from.
    $this->actingAs($chain['hod'])->get(route('correspondence.attachments.show', $attachment))->assertStatus(409);
});

test('a message whose subject contains an application number is imported, others are ignored', function () {
    Notification::fake();
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = createApplicationInDepartment($department, createStudentUser($department));
    $application->update(['application_no' => 'SE-2026-000010']);
    $account = connectGmail($admin);
    $number = $application->application_no;

    // The portal must have sent at least one email for the application,
    // otherwise trackSubjectMatches will not track the thread.
    CorrespondenceMessage::factory()->create([
        'application_id' => $application->id,
        'from_user_id' => $admin->id,
        'is_imported' => false,
    ]);

    fakeMailbox(
        [
            'office-thread' => ['historyId' => '5', 'messages' => [
                gmailMessage('office-1', 'office-thread', 'Accounts Office <accounts@outside.test>', $admin->email, 'The fee was received.', ['subject' => "Re: Fee ({$number})"]),
            ]],
            'lunch-thread' => ['historyId' => '6', 'messages' => [
                gmailMessage('lunch-1', 'lunch-thread', 'friend@outside.test', $admin->email, 'Lunch?', ['subject' => 'Lunch tomorrow']),
            ]],
            'unknown-thread' => ['historyId' => '7', 'messages' => [
                gmailMessage('unknown-1', 'unknown-thread', 'friend@outside.test', $admin->email, 'Hello', ['subject' => 'About SE-2020-999999']),
            ]],
        ],
        fn (string $query) => [
            ['id' => 'office-1', 'threadId' => 'office-thread'],
            ['id' => 'lunch-1', 'threadId' => 'lunch-thread'],
            ['id' => 'unknown-1', 'threadId' => 'unknown-thread'],
        ],
    );

    $result = app(SyncGmailReplies::class)->handle($account);

    expect($result['imported'])->toBe(1)
        ->and($result['threads'])->toBe(1);

    $message = CorrespondenceMessage::query()->where('is_imported', true)->sole();
    expect($message->application_id)->toBe($application->id)
        ->and($message->from_party)->toBe(CorrespondenceParty::Office)
        ->and($message->from_user_id)->toBeNull()
        ->and($message->from_email)->toBe('accounts@outside.test')
        ->and($message->to_party)->toBe(CorrespondenceParty::AdminOfficer)
        ->and($message->body)->toBe('The fee was received.');
});

test('a personal email whose subject contains an application number is not imported when the portal never emailed for that application', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = createApplicationInDepartment($department, createStudentUser($department));
    $application->update(['application_no' => 'SE-2026-000010']);
    $account = connectGmail($admin);

    // No portal-sent correspondence message exists for this application.
    fakeMailbox(
        ['personal-thread' => ['historyId' => '5', 'messages' => [
            gmailMessage('personal-1', 'personal-thread', 'friend@gmail.com', $admin->email, 'Check this out', ['subject' => 'Re: Attendance shortage (SE-2026-000010)']),
        ]]],
        fn (string $query) => [['id' => 'personal-1', 'threadId' => 'personal-thread']],
    );

    $result = app(SyncGmailReplies::class)->handle($account);

    expect($result['imported'])->toBe(0)
        ->and($result['threads'])->toBe(0)
        ->and(CorrespondenceMessage::query()->where('is_imported', true)->exists())->toBeFalse();
});

test('a subject match on an application the staff member cannot see is not imported', function () {
    $admin = createAdminOfficer();
    $otherDepartment = Department::factory()->create();
    $foreignApplication = createApplicationInDepartment($otherDepartment, createStudentUser($otherDepartment));
    $foreignApplication->update(['application_no' => 'XX-2026-000020']);
    $account = connectGmail($admin);

    fakeMailbox(
        ['t' => ['historyId' => '1', 'messages' => [
            gmailMessage('m-1', 't', 'friend@outside.test', $admin->email, 'Hi', ['subject' => "Re: ({$foreignApplication->application_no})"]),
        ]]],
        fn (string $query) => [['id' => 'm-1', 'threadId' => 't']],
    );

    $result = app(SyncGmailReplies::class)->handle($account);

    expect($result['imported'])->toBe(0)
        ->and($result['threads'])->toBe(0)
        ->and(CorrespondenceMessage::query()->where('is_imported', true)->exists())->toBeFalse();
});

test('a revoked Google connection marks the account as needing a reconnect', function () {
    $admin = createAdminOfficer();
    $account = GoogleAccount::factory()->expired()->create(['user_id' => $admin->id]);
    Http::preventStrayRequests();
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

    $result = app(SyncGmailReplies::class)->handle($account);

    expect($result['status'])->toBe('needs_reconnect')
        ->and($result['imported'])->toBe(0)
        ->and($account->fresh()->needs_reconnect)->toBeTrue();

    // Later runs do not call Google at all until the staff member reconnects.
    Http::assertSentCount(1);
    app(SyncGmailReplies::class)->handle($account->fresh());
    Http::assertSentCount(1);
});

test('an account without read access is not synced and is asked to reconnect', function () {
    $chain = replyChain();
    $chain['account']->delete();
    GoogleAccount::factory()->sendOnly()->create(['user_id' => $chain['admin']->id, 'google_email' => $chain['admin']->email]);
    Http::preventStrayRequests();
    Http::fake();

    $result = app(SyncGmailReplies::class)->handle($chain['admin']->googleAccount()->first());

    expect($result['status'])->toBe('missing_scope');
    Http::assertNothingSent();

    Livewire::actingAs($chain['admin'])
        ->test(Thread::class, ['application' => $chain['application']])
        ->assertSee('Reconnect Gmail to receive replies.')
        ->assertDontSee('Refresh now');
});

test('Refresh now imports replies for the application and is rate limited', function () {
    Notification::fake();
    $chain = replyChain();
    fakeMailbox(threadWithHodReply($chain));

    $component = Livewire::actingAs($chain['admin'])
        ->test(Thread::class, ['application' => $chain['application']])
        ->assertSee('Refresh now')
        ->call('refreshNow');

    expect(CorrespondenceMessage::query()->where('is_imported', true)->count())->toBe(1);

    $searches = fn () => Http::recorded(fn (Request $request) => parse_url($request->url(), PHP_URL_PATH) === '/gmail/v1/users/me/messages')->count();
    $component->call('refreshNow')->call('refreshNow')->call('refreshNow');
    expect($searches())->toBe(4);

    $component->call('refreshNow');
    expect($searches())->toBe(4);
});

test('a sync that imports nothing writes no audit entry', function () {
    $chain = replyChain();
    fakeMailbox();

    $result = app(SyncGmailReplies::class)->handle($chain['account']);

    expect($result['imported'])->toBe(0)
        ->and($result['status'])->toBe('ok')
        ->and(Activity::query()->where('description', 'gmail replies synced')->exists())->toBeFalse();
});

test('a failed sync is audit logged', function () {
    $admin = createAdminOfficer();
    $account = GoogleAccount::factory()->expired()->create(['user_id' => $admin->id]);
    Http::preventStrayRequests();
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

    app(SyncGmailReplies::class)->handle($account);

    $entry = Activity::query()->where('description', 'gmail replies synced')->sole();
    expect($entry->properties['status'])->toBe('needs_reconnect');
});

test('a sync that imports a message is audit logged with counts only', function () {
    Notification::fake();
    $chain = replyChain();
    fakeMailbox(threadWithHodReply($chain));

    app(SyncGmailReplies::class)->handle($chain['account']);

    $entry = Activity::query()->where('description', 'gmail replies synced')->sole();
    expect($entry->causer_id)->toBe($chain['admin']->id)
        ->and($entry->properties->toArray())->toBe(['status' => 'ok', 'threads' => 1, 'imported' => 1, 'duplicates' => 1, 'skipped' => 0])
        ->and(json_encode($entry->properties))->not->toContain('Please see the attached note.');

    expect(Activity::query()->where('subject_type', CorrespondenceMessage::class)->where('subject_id', CorrespondenceMessage::query()->where('is_imported', true)->value('id'))->exists())->toBeFalse();
});

test('the schedule queues a sync for connected Admin Officers, HODs and Deans that allow reading replies', function () {
    Queue::fake();
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $hod = createHod($department);
    $sendOnly = createAdminOfficer($department);
    $revoked = createHod();
    $superAdmin = createSuperAdmin();

    $eligible = [connectGmail($admin), connectGmail($hod)];
    GoogleAccount::factory()->sendOnly()->create(['user_id' => $sendOnly->id]);
    GoogleAccount::factory()->needsReconnect()->create(['user_id' => $revoked->id]);
    connectGmail($superAdmin);

    $this->artisan('gmail:sync-replies')->assertSuccessful();

    Queue::assertPushed(SyncGmailRepliesForAccount::class, 2);
    foreach ($eligible as $account) {
        Queue::assertPushed(SyncGmailRepliesForAccount::class, fn (SyncGmailRepliesForAccount $job) => $job->account->is($account));
    }

    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'gmail:sync-replies'));
    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *');
});

test('connecting Gmail asks for gmail.send and gmail.readonly with incremental authorization, never modify access', function () {
    config([
        'services.google.client_id' => 'client-id',
        'services.google.client_secret' => 'client-secret',
        'services.google.redirect' => 'http://localhost/auth/google/callback',
    ]);

    $location = $this->actingAs(createAdminOfficer())->get(route('google.connect'))->assertRedirect()->headers->get('Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    expect(explode(' ', $query['scope']))->toContain(GoogleAccount::GMAIL_SEND_SCOPE, GoogleAccount::GMAIL_READONLY_SCOPE)
        ->and($query['scope'])->not->toContain('gmail.modify')
        ->and($query['scope'])->not->toContain('mail.google.com')
        ->and($query['access_type'])->toBe('offline')
        ->and($query['prompt'])->toBe('consent')
        ->and($query['include_granted_scopes'])->toBe('true');
});

test('an email body is reduced to safe plain text without markup or quoted history', function () {
    $message = gmailMessage('m-1', 't-1', 'Sender <sender@outside.test>', 'to@outside.test', '', [
        'html' => '<p>Hello&nbsp;there</p><script>alert(1)</script><div>Fee paid.</div><div>On Mon, 2 Nov 2026, Admin wrote:</div><div>&gt; old text</div>',
    ]);

    $parsed = app(GmailMessageParser::class)->parse($message);

    expect($parsed->body)->not->toContain('<')
        ->and($parsed->body)->not->toContain('alert')
        ->and($parsed->body)->not->toContain('old text')
        ->and($parsed->body)->toContain('Fee paid.')
        ->and($parsed->from)->toBe('sender@outside.test')
        ->and($parsed->fromName)->toBe('Sender');
});

test('an imported reply keeps the Gmail time in the app timezone and wrapped quote lines are removed', function () {
    $chain = replyChain();
    $sentAt = Carbon\Carbon::parse('2026-11-04 20:19:00', 'UTC');
    $body = 'Thanks, noted.

On Wed, 4 Nov 2026 at 1:00 AM Some Long Name
<some.long.name@superior.edu.pk> wrote:
> Please advise.';
    fakeMailbox(threadWithHodReply($chain, ['date' => $sentAt, 'body' => $body]));

    app(SyncGmailReplies::class)->handle($chain['account']);

    $message = CorrespondenceMessage::query()->where('is_imported', true)->sole()->fresh();
    expect($message->sent_at->format('Y-m-d H:i'))->toBe('2026-11-05 01:19')
        ->and($message->created_at->format('Y-m-d H:i'))->toBe('2026-11-05 01:19')
        ->and($message->body)->toBe('Thanks, noted.');
});

test('Reply and Reply all are offered on an imported email reply', function () {
    $chain = replyChain();
    fakeMailbox(threadWithHodReply($chain));
    app(SyncGmailReplies::class)->handle($chain['account']);
    $message = CorrespondenceMessage::query()->where('is_imported', true)->sole();

    expect($chain['admin']->can('reply', $message))->toBeTrue()
        ->and($chain['admin']->can('replyAll', $message))->toBeTrue()
        ->and($chain['other']->can('replyAll', $message))->toBeFalse();
});

test('an imported email with two To addresses stores both, shows both staff the email and pre-fills Reply all with both', function () {
    Notification::fake();
    $chain = replyChain();
    $mailbox = threadWithHodReply($chain);
    $mailbox['thread-1']['messages'][1] = gmailMessage('hod-reply-1', 'thread-1', $chain['hod']->email, $chain['admin']->email.', '.$chain['other']->email, 'Please see the attached note.', [
        'message_id' => 'hod-reply-1@mail.test',
        'cc' => 'someone@outside.test',
    ]);
    fakeMailbox($mailbox);

    app(SyncGmailReplies::class)->handle($chain['account']);

    $message = CorrespondenceMessage::query()->where('is_imported', true)->sole();
    expect($message->to_emails)->toBe([strtolower($chain['admin']->email), strtolower($chain['other']->email)])
        ->and(CorrespondenceMessage::query()->visibleTo($chain['other'])->whereKey($message->id)->exists())->toBeTrue();

    $defaults = app(ReplyToMessage::class)->defaultRecipients($message, $chain['admin'], true);

    expect($defaults['to'])->toBe(['hod', 'admin_officer'])
        ->and($defaults['cc'])->toBe(['email:someone@outside.test']);
});

test('a sync fills the To addresses of an imported email stored before and makes it readable to everyone on it', function () {
    Notification::fake();
    $chain = replyChain();
    $mailbox = threadWithHodReply($chain);
    $mailbox['thread-1']['messages'][1] = gmailMessage('hod-reply-1', 'thread-1', $chain['hod']->email, $chain['admin']->email.', '.$chain['other']->email, 'Please see the attached note.', [
        'message_id' => 'hod-reply-1@mail.test',
    ]);
    fakeMailbox($mailbox);
    app(SyncGmailReplies::class)->handle($chain['account']);

    $message = CorrespondenceMessage::query()->where('is_imported', true)->sole();
    $message->forceFill(['to_emails' => null])->save();
    $message->participants()->detach($chain['other']->id);
    $mailbox['thread-1']['historyId'] = '101';
    fakeMailbox($mailbox);

    app(SyncGmailReplies::class)->handle($chain['account']->refresh());

    expect($message->refresh()->to_emails)->toBe([strtolower($chain['admin']->email), strtolower($chain['other']->email)])
        ->and($message->participants()->pluck('users.id')->all())->toContain($chain['other']->id)
        ->and(DB::table('correspondence_message_participants')->where('correspondence_message_id', $message->id)->where('user_id', $chain['admin']->id)->value('gmail_message_id'))->toBe('hod-reply-1');
});

test('the sender header of an imported email uses the same names as the From line, for every sender type', function () {
    Notification::fake();
    $chain = replyChain();
    Setting::set(ForwardApplication::REGISTRAR_EMAIL_SETTING, 'Registrar.Inbox@example.test');
    Setting::set(ForwardApplication::REGISTRAR_NAME_SETTING, 'Mr. Kamran');
    OfficeContact::factory()->create(['office_id' => Office::factory()->create(['name' => 'Accounts'])->id, 'name' => 'Ali Raza', 'email' => 'ali@superior.edu.pk']);
    $mailbox = threadWithHodReply($chain);
    $mailbox['thread-1']['messages'][] = gmailMessage('office-reply-1', 'thread-1', 'ali@superior.edu.pk', $chain['admin']->email, 'Done.', ['message_id' => 'office-reply-1@mail.test']);
    $mailbox['thread-1']['messages'][] = gmailMessage('registrar-reply-1', 'thread-1', 'registrar.inbox@example.test', $chain['admin']->email, 'Approved.', ['message_id' => 'registrar-reply-1@mail.test']);
    $mailbox['thread-1']['messages'][] = gmailMessage('stranger-reply-1', 'thread-1', 'stranger@outside.test', $chain['admin']->email, 'Hello there.', ['message_id' => 'stranger-reply-1@mail.test']);
    fakeMailbox($mailbox);
    app(SyncGmailReplies::class)->handle($chain['account']);

    $open = function (string $fromEmail, string $expected) use ($chain) {
        $message = CorrespondenceMessage::query()->where('is_imported', true)->where('from_email', $fromEmail)->sole();

        Livewire::actingAs($chain['admin'])
            ->test(Thread::class, ['application' => $chain['application']])
            ->call('selectConversation', $message->conversation->ulid)
            ->assertSeeHtml('data-test="sender-'.$message->id.'">'.$expected);
    };

    $open(strtolower($chain['hod']->email), e($chain['hod']->name).' · HOD<');
    $open('registrar.inbox@example.test', 'Mr. Kamran · Registrar<');
    $open('ali@superior.edu.pk', 'Ali Raza (Accounts) · ');
    $open('stranger@outside.test', 'stranger@outside.test · ');
});
