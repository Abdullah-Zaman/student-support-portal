<?php

use App\Jobs\SendMailboxDraft;
use App\Livewire\Mailbox\Compose;
use App\Models\GoogleAccount;
use App\Models\User;
use App\Support\Gmail\MailboxClient;
use App\Support\Mailbox\InvalidOutgoingMail;
use App\Support\Mailbox\OutgoingAddresses;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    Sleep::fake();
    Queue::fake();
    config(['mail.always_to' => null, 'mail.students_to' => null]);
});

function composeHod(): User
{
    $hod = createHod();
    $hod->forceFill(['mailbox_enabled' => true])->save();
    GoogleAccount::factory()->create([
        'user_id' => $hod->id,
        'google_email' => 'hod@superior.edu.pk',
        'scopes' => 'openid email profile '.GoogleAccount::GMAIL_MODIFY_SCOPE,
    ]);

    return $hod->refresh();
}

function fakeComposeGmail(array $headers = [], string $text = 'ORIGINAL-SECRET text', array $parts = []): void
{
    Http::preventStrayRequests();
    Http::fake([
        'gmail.googleapis.com/upload/gmail/v1/users/me/drafts*' => Http::response(['id' => 'd1']),
        'gmail.googleapis.com/gmail/v1/users/me/drafts/send' => Http::response(['id' => 'sent1', 'threadId' => 't1']),
        'gmail.googleapis.com/upload/gmail/v1/users/me/messages/send*' => Http::response(['id' => 'sent1', 'threadId' => 't1']),
        'gmail.googleapis.com/gmail/v1/users/me/drafts/*' => Http::response(['id' => 'r1']),
        'gmail.googleapis.com/gmail/v1/users/me/drafts' => Http::response(['id' => 'r1']),
        'gmail.googleapis.com/gmail/v1/users/me/messages/m1/attachments/*' => Http::response(['data' => rtrim(strtr(base64_encode("%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF"), '+/', '-_'), '=')]),
        'gmail.googleapis.com/gmail/v1/users/me/messages/m1*' => Http::response([
            'id' => 'm1',
            'threadId' => 't1',
            'internalDate' => (string) (now()->getTimestamp() * 1000),
            'payload' => [
                'mimeType' => 'multipart/mixed',
                'headers' => array_merge([
                    ['name' => 'From', 'value' => 'Dr Ali <ali@example.test>'],
                    ['name' => 'To', 'value' => 'hod@superior.edu.pk, sara@example.test'],
                    ['name' => 'Cc', 'value' => 'omar@example.test'],
                    ['name' => 'Subject', 'value' => 'Budget'],
                    ['name' => 'Message-ID', 'value' => '<orig@example.test>'],
                ], $headers),
                'parts' => array_merge([[
                    'mimeType' => 'text/plain',
                    'body' => ['data' => rtrim(strtr(base64_encode($text), '+/', '-_'), '=')],
                ]], $parts),
            ],
        ]),
    ]);
}

function sentMime(): string
{
    $sent = Http::recorded(fn (Request $request) => str_contains($request->url(), 'users/me/drafts?uploadType'));

    return (string) $sent->last()[0]->body();
}

test('an Admin Officer and a HOD without the setting cannot open the compose page', function () {
    $this->actingAs(createAdminOfficer())->get(route('mailbox.compose'))->assertForbidden();
    $this->actingAs(createHod())->get(route('mailbox.compose'))->assertForbidden();
});

test('sending a new email goes out from the user own Gmail and returns to Sent', function () {
    fakeComposeGmail();

    Livewire::actingAs(composeHod())->test(Compose::class)
        ->set('to', 'Dr.Ali@Example.test; sara@example.test')
        ->set('subject', 'Hello there')
        ->set('body', 'Meeting at ten.')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('pendingDraftId', 'd1')
        ->assertNoRedirect()
        ->call('finish')
        ->assertRedirect(route('mailbox.index', ['folder' => 'sent']));

    $mime = sentMime();
    expect($mime)->toContain('Subject: Hello there')->toContain('dr.ali@example.test')->toContain('sara@example.test')->toContain('Meeting at ten.');
});

test('a reply fills the recipients, quotes the original at send time and keeps the thread', function () {
    fakeComposeGmail();

    $component = Livewire::actingAs(composeHod())->withQueryParams(['mode' => 'reply', 'message' => 'm1'])->test(Compose::class)
        ->assertSet('to', 'ali@example.test')
        ->assertSet('cc', '')
        ->assertSet('subject', 'Re: Budget')
        ->set('body', 'Approved.')
        ->call('send')
        ->assertHasNoErrors();

    $mime = sentMime();
    expect($mime)->toContain('In-Reply-To: <orig@example.test>')->toContain('References: <orig@example.test>')
        ->toContain('Approved.')->toContain('> ORIGINAL-SECRET text')
        ->and(json_encode($component->snapshot))->not->toContain('ORIGINAL-SECRET');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'users/me/drafts?uploadType') && str_contains($request->body(), '"threadId":"t1"'));
});

test('reply all adds everyone else but not the user', function () {
    fakeComposeGmail();

    Livewire::actingAs(composeHod())->withQueryParams(['mode' => 'replyAll', 'message' => 'm1'])->test(Compose::class)
        ->assertSet('to', 'ali@example.test')
        ->assertSet('cc', 'sara@example.test, omar@example.test');
});

test('a forward carries the original text and its attachments unless switched off', function () {
    $pdf = [[
        'mimeType' => 'application/pdf', 'filename' => 'plan.pdf', 'partId' => '1',
        'body' => ['attachmentId' => 'att1', 'size' => 8],
    ]];
    fakeComposeGmail(parts: $pdf);

    Livewire::actingAs(composeHod())->withQueryParams(['mode' => 'forward', 'message' => 'm1'])->test(Compose::class)
        ->assertSet('subject', 'Fwd: Budget')
        ->assertSet('originalAttachmentCount', 1)
        ->set('to', 'dean@example.test')
        ->set('body', 'FYI')
        ->call('send')
        ->assertHasNoErrors();

    expect(sentMime())->toContain('Forwarded message')->toContain('ORIGINAL-SECRET text')->toContain('plan.pdf');

    Livewire::actingAs(composeHod())->withQueryParams(['mode' => 'forward', 'message' => 'm1'])->test(Compose::class)
        ->set('to', 'dean@example.test')
        ->set('body', 'FYI again')
        ->set('includeOriginalAttachments', false)
        ->call('send');

    expect(sentMime())->not->toContain('plan.pdf');
});

test('uploaded files are attached to the email', function () {
    fakeComposeGmail();

    Livewire::actingAs(composeHod())->test(Compose::class)
        ->set('to', 'sara@example.test')
        ->set('subject', 'Files')
        ->set('body', 'See attached.')
        ->set('files', [UploadedFile::fake()->createWithContent('notes.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")])
        ->call('send')
        ->assertHasNoErrors();

    expect(sentMime())->toContain('notes.pdf');
});

test('line breaks and control characters are refused in recipients and subject, and nothing is sent', function (string $field, string $value) {
    fakeComposeGmail();

    Livewire::actingAs(composeHod())->test(Compose::class)
        ->set('to', 'sara@example.test')
        ->set('subject', 'Hi')
        ->set('body', 'Text')
        ->set($field, $value)
        ->call('send')
        ->assertHasErrors([$field]);

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'users/me/drafts?uploadType'));
})->with([
    'to with CRLF and Bcc' => ['to', "a@example.test\r\nBcc: evil@example.test"],
    'to with LF' => ['to', "a@example.test\nb@example.test"],
    'cc with NUL' => ['cc', "a@example.test\0"],
    'bcc with CR' => ['bcc', "a@example.test\rX"],
    'subject with CRLF' => ['subject', "Hi\r\nBcc: evil@example.test"],
    'subject with NUL' => ['subject', "Hi\0"],
    'body with NUL' => ['body', "Text\0"],
    'to not an address' => ['to', 'not-an-address'],
    'to with display name' => ['to', 'Evil <evil@example.test>'],
]);

test('more recipients than the confirm threshold need a confirmation', function () {
    fakeComposeGmail();
    config(['mailbox.send.confirm_above' => 1]);

    Livewire::actingAs(composeHod())->test(Compose::class)
        ->set('to', 'a@example.test, b@example.test')
        ->set('subject', 'Hi')
        ->set('body', 'Text')
        ->call('send')
        ->assertSet('confirmRecipients', 2)
        ->assertNoRedirect()
        ->set('confirmed', true)
        ->call('send')
        ->assertSet('pendingDraftId', 'd1');
});

test('the draft autosaves to Gmail Drafts only, creating then updating the same draft', function () {
    fakeComposeGmail();

    Livewire::actingAs(composeHod())->test(Compose::class)
        ->set('to', 'sara@example.test, half-typed')
        ->set('subject', 'Draft subject')
        ->set('body', 'Half a thought')
        ->call('saveDraft')
        ->assertSet('draftId', 'r1')
        ->assertSet('draftNotice', 'Draft saved')
        ->set('body', 'More of the thought')
        ->call('saveDraft');

    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/users/me/drafts'));
    Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && str_ends_with($request->url(), '/drafts/r1'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'users/me/drafts?uploadType'));
});

test('an empty form is not saved as a draft', function () {
    fakeComposeGmail();

    Livewire::actingAs(composeHod())->test(Compose::class)->call('saveDraft');

    Http::assertNothingSent();
});

test('sending removes the autosaved draft', function () {
    fakeComposeGmail();

    Livewire::actingAs(composeHod())->test(Compose::class)
        ->set('to', 'sara@example.test')
        ->set('subject', 'Hi')
        ->set('body', 'Text')
        ->call('saveDraft')
        ->call('send')
        ->assertSet('draftId', '');

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/drafts/r1'));
});

test('locked ids cannot be tampered with from the browser', function (string $property, string $value) {
    fakeComposeGmail();

    expect(fn () => Livewire::actingAs(composeHod())->test(Compose::class)->set($property, $value))
        ->toThrow(CannotUpdateLockedPropertyException::class);
})->with([
    'message id' => ['messageId', 'm2'],
    'thread id' => ['threadId', 't2'],
    'draft id' => ['draftId', 'r2'],
    'mode' => ['mode', 'forward'],
]);

test('a bad message id in the link falls back to a new email', function () {
    fakeComposeGmail();

    Livewire::actingAs(composeHod())->withQueryParams(['mode' => 'reply', 'message' => '../../x'])->test(Compose::class)
        ->assertSet('mode', 'new')
        ->assertSet('messageId', '');

    Http::assertNothingSent();
});

test('every action re-checks the policy once the mailbox is switched off', function () {
    fakeComposeGmail();
    $hod = composeHod();

    $component = Livewire::actingAs($hod)->test(Compose::class)
        ->set('to', 'sara@example.test')
        ->set('subject', 'Hi')
        ->set('body', 'Text');
    $hod->forceFill(['mailbox_enabled' => false])->save();

    $component->call('send')->assertForbidden();
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'users/me/drafts?uploadType'));
});

test('address parsing is strict', function () {
    expect(OutgoingAddresses::parse('A@Example.test, b@example.test;a@example.test'))->toBe(['a@example.test', 'b@example.test'])
        ->and(OutgoingAddresses::parseLeniently("ok@example.test, nope\r\nx@example.test"))->toBe(['ok@example.test', 'x@example.test'])
        ->and(fn () => OutgoingAddresses::parse('a@example.test>'))->toThrow(InvalidOutgoingMail::class)
        ->and(fn () => OutgoingAddresses::parse("a@example.test\0"))->toThrow(InvalidOutgoingMail::class);
});

test('Send queues a delayed job that holds only ids, and closing the tab does not cancel it', function () {
    fakeComposeGmail();
    $hod = composeHod();

    Livewire::actingAs($hod)->test(Compose::class)
        ->set('to', 'secret-recipient@example.test')
        ->set('subject', 'SECRET-SUBJECT')
        ->set('body', 'SECRET-BODY')
        ->call('send')
        ->assertReturned(true);

    Queue::assertPushed(SendMailboxDraft::class, function (SendMailboxDraft $job) use ($hod): bool {
        $payload = serialize($job);

        return $job->userId === $hod->id && $job->draftId === 'd1'
            && $job->delay->getTimestamp() - now()->getTimestamp() >= 9
            && ! str_contains($payload, 'SECRET') && ! str_contains($payload, 'secret-recipient');
    });

    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), 'drafts/send'));
});

test('Undo removes the Gmail draft so the queued job finds nothing to send', function () {
    fakeComposeGmail();
    $hod = composeHod();

    Livewire::actingAs($hod)->test(Compose::class)
        ->set('to', 'sara@example.test')
        ->set('subject', 'Hi')
        ->set('body', 'Text')
        ->call('send')
        ->assertSet('pendingDraftId', 'd1')
        ->call('undo')
        ->assertSet('pendingDraftId', '')
        ->assertNoRedirect();

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/drafts/d1'));
});

test('Undo after the draft was already sent goes to Sent instead of pretending it was stopped', function () {
    Http::fake(['gmail.googleapis.com/gmail/v1/users/me/drafts/d1' => Http::response([], 404)]);
    fakeComposeGmail();

    Livewire::actingAs(composeHod())->test(Compose::class)
        ->set('to', 'sara@example.test')
        ->set('subject', 'Hi')
        ->set('body', 'Text')
        ->call('send')
        ->call('undo')
        ->assertRedirect(route('mailbox.index', ['folder' => 'sent']));
});

test('the job sends the draft by id and counts it, and does nothing for an undone draft', function () {
    fakeComposeGmail();
    $hod = composeHod();
    $client = app(MailboxClient::class);

    (new SendMailboxDraft($hod->id, 'd1'))->handle($client);

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'drafts/send') && $request['id'] === 'd1');
    expect(RateLimiter::attempts('mailbox-send-hour:'.$hod->id))->toBe(1);
});

test('the job does nothing and counts nothing for an undone draft', function () {
    Http::fake(['gmail.googleapis.com/gmail/v1/users/me/drafts/send' => Http::response([], 404)]);
    fakeComposeGmail();
    $hod = composeHod();

    (new SendMailboxDraft($hod->id, 'gone'))->handle(app(MailboxClient::class));

    expect(RateLimiter::attempts('mailbox-send-hour:'.$hod->id))->toBe(0);
});

test('the job refuses a user whose mailbox was switched off meanwhile', function () {
    fakeComposeGmail();
    $hod = composeHod();
    $hod->forceFill(['mailbox_enabled' => false])->save();

    expect(fn () => (new SendMailboxDraft($hod->id, 'd1'))->handle(app(MailboxClient::class)))
        ->toThrow(AuthorizationException::class);

    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), 'drafts/send'));
});

test('the sending limit stops Send before any draft is created or job queued', function () {
    fakeComposeGmail();
    config(['mailbox.send.per_hour' => 1]);
    $hod = composeHod();
    RateLimiter::hit('mailbox-send-hour:'.$hod->id, 3600);

    Livewire::actingAs($hod)->test(Compose::class)
        ->set('to', 'sara@example.test')
        ->set('subject', 'Hi')
        ->set('body', 'Text')
        ->call('send')
        ->assertReturned(false)
        ->assertSet('pendingDraftId', '');

    Queue::assertNothingPushed();
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'users/me/drafts?uploadType'));
});

test('changing the recipients withdraws the confirmation', function () {
    Livewire::actingAs(composeHod())->test(Compose::class)
        ->set('confirmed', true)
        ->set('to', 'someone@example.test')
        ->assertSet('confirmed', false)
        ->set('confirmed', true)
        ->set('bcc', 'other@example.test')
        ->assertSet('confirmed', false);
});

test('a queued send that fails rings the sender\'s bell and gives its place back', function () {
    fakeComposeGmail();
    $hod = composeHod();
    $job = new SendMailboxDraft($hod->id, 'd1');

    $job->failed(new RuntimeException('boom'));

    expect($hod->notifications()->count())->toBe(1)
        ->and($hod->notifications()->first()->data['message'])->toContain('could not be sent');
});
