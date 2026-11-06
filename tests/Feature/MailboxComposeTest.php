<?php

use App\Livewire\Mailbox\Compose;
use App\Models\GoogleAccount;
use App\Models\User;
use App\Support\Mailbox\InvalidOutgoingMail;
use App\Support\Mailbox\OutgoingAddresses;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    Sleep::fake();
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
        'gmail.googleapis.com/upload/gmail/v1/users/me/messages/send*' => Http::response(['id' => 'sent1', 'threadId' => 't1']),
        'gmail.googleapis.com/gmail/v1/users/me/drafts/*' => Http::response(['id' => 'r1']),
        'gmail.googleapis.com/gmail/v1/users/me/drafts' => Http::response(['id' => 'r1']),
        'gmail.googleapis.com/gmail/v1/users/me/messages/m1/attachments/*' => Http::response(['data' => rtrim(strtr(base64_encode('PDFBYTES'), '+/', '-_'), '=')]),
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
    $sent = Http::recorded(fn (Request $request) => str_contains($request->url(), 'messages/send'));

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
        ->call('prepare')->assertHasNoErrors()
        ->call('send')
        ->assertHasNoErrors()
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

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'messages/send') && str_contains($request->body(), '"threadId":"t1"'));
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
        ->set('files', [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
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

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'messages/send'));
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
        ->assertRedirect();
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
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'messages/send'));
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
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'messages/send'));
});

test('address parsing is strict', function () {
    expect(OutgoingAddresses::parse('A@Example.test, b@example.test;a@example.test'))->toBe(['a@example.test', 'b@example.test'])
        ->and(OutgoingAddresses::parseLeniently("ok@example.test, nope\r\nx@example.test"))->toBe(['ok@example.test', 'x@example.test'])
        ->and(fn () => OutgoingAddresses::parse('a@example.test>'))->toThrow(InvalidOutgoingMail::class)
        ->and(fn () => OutgoingAddresses::parse("a@example.test\0"))->toThrow(InvalidOutgoingMail::class);
});
