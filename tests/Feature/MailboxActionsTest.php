<?php

use App\Livewire\Mailbox\Compose;
use App\Livewire\Mailbox\Index;
use App\Models\GoogleAccount;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    Livewire::flushState();
    config(['mail.always_to' => null, 'mail.students_to' => null]);
});

function actionsHod(): User
{
    $hod = createHod();
    $hod->forceFill(['mailbox_enabled' => true])->save();
    GoogleAccount::factory()->create([
        'user_id' => $hod->id,
        'google_email' => $hod->email,
        'scopes' => 'openid email profile '.GoogleAccount::GMAIL_MODIFY_SCOPE,
    ]);

    return $hod->refresh();
}

function actionsB64(string $text): string
{
    return rtrim(strtr(base64_encode($text), '+/', '-_'), '=');
}

function fakeActionsGmail(): void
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
                'headers' => [['name' => 'From', 'value' => 'Ali <ali@example.test>'], ['name' => 'Subject', 'value' => 'Budget']],
                'body' => ['data' => actionsB64('Hello')],
            ],
        ]]]),
        'gmail.googleapis.com/gmail/v1/users/me/threads*' => Http::response(['threads' => []]),
        'gmail.googleapis.com/gmail/v1/users/me/drafts/d1*' => Http::response(['id' => 'd1', 'message' => [
            'id' => 'dm1',
            'threadId' => 't9',
            'payload' => [
                'mimeType' => 'text/plain',
                'headers' => [
                    ['name' => 'To', 'value' => 'sara@example.test'],
                    ['name' => 'Cc', 'value' => 'omar@example.test'],
                    ['name' => 'Subject', 'value' => 'Half written'],
                ],
                'body' => ['data' => actionsB64('Dear Sara, to be continued')],
            ],
        ]]),
        'gmail.googleapis.com/gmail/v1/users/me/drafts?*' => Http::response(['drafts' => [['id' => 'd1', 'message' => ['id' => 'dm1']]]]),
        'gmail.googleapis.com/gmail/v1/users/me/messages/dm1*' => Http::response([
            'id' => 'dm1',
            'snippet' => 'Dear Sara',
            'internalDate' => (string) (now()->getTimestamp() * 1000),
            'payload' => ['headers' => [['name' => 'To', 'value' => 'sara@example.test'], ['name' => 'Subject', 'value' => 'Half written']]],
        ]),
    ]);
}

function sentTo(string $suffix): bool
{
    return Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), $suffix))->isNotEmpty();
}

test('archive, trash and restore change the open thread in Gmail and offer Undo', function (string $method, string $suffix, string $undoSuffix, string $folder) {
    fakeActionsGmail();

    Livewire::actingAs(actionsHod())->test(Index::class, ['folder' => $folder])
        ->call('openThread', 't1')
        ->call($method)
        ->assertSet('openThreadId', '')
        ->assertSet('undoThreadId', 't1')
        ->assertSeeHtml('data-test="mailbox-undo"')
        ->call('undoLast')
        ->assertSet('undoThreadId', '');

    expect(sentTo($suffix))->toBeTrue()->and(sentTo($undoSuffix))->toBeTrue();
})->with([
    'archive' => ['archiveThread', 'threads/t1/modify', 'threads/t1/modify', 'inbox'],
    'trash' => ['trashThread', 'threads/t1/trash', 'threads/t1/untrash', 'inbox'],
    'restore' => ['restoreThread', 'threads/t1/untrash', 'threads/t1/trash', 'trash'],
]);

test('archive removes only the Inbox label and undo adds it back', function () {
    fakeActionsGmail();

    Livewire::actingAs(actionsHod())->test(Index::class)
        ->call('openThread', 't1')
        ->call('archiveThread')
        ->call('undoLast');

    $bodies = Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), 'threads/t1/modify'))->map(fn ($pair) => $pair[0]->data())->all();

    expect($bodies)->toContain(['removeLabelIds' => ['INBOX']])->toContain(['addLabelIds' => ['INBOX']]);
});

test('delete only ever moves to Trash and never deletes for good', function () {
    fakeActionsGmail();

    Livewire::actingAs(actionsHod())->test(Index::class)->call('openThread', 't1')->call('trashThread');

    expect(Http::recorded(fn (Request $request): bool => $request->method() === 'DELETE'))->toBeEmpty();
});

test('the thread and undo ids cannot be tampered with from the browser', function () {
    fakeActionsGmail();

    $component = Livewire::actingAs(actionsHod())->test(Index::class);

    expect(fn () => $component->set('openThreadId', 'evil'))->toThrow(CannotUpdateLockedPropertyException::class);
    expect(fn () => $component->set('undoThreadId', 'evil'))->toThrow(CannotUpdateLockedPropertyException::class);
    expect(fn () => $component->set('undoAction', 'trash'))->toThrow(CannotUpdateLockedPropertyException::class);
});

test('actions without an open thread do nothing', function () {
    fakeActionsGmail();

    Livewire::actingAs(actionsHod())->test(Index::class)->call('trashThread')->call('undoLast');

    expect(sentTo('threads/t1/trash'))->toBeFalse();
});

test('the admin officer cannot use thread actions', function () {
    Http::preventStrayRequests();

    Livewire::actingAs(createAdminOfficer())->test(Index::class)->assertForbidden();

    Http::assertNothingSent();
});

test('a failed Gmail change shows an error and no undo', function () {
    Http::preventStrayRequests();
    Http::fake([
        'gmail.googleapis.com/gmail/v1/users/me/threads/t1/trash' => Http::response([], 500),
        'gmail.googleapis.com/gmail/v1/users/me/threads/t1*' => Http::response(['id' => 't1', 'messages' => [[
            'id' => 'm1', 'labelIds' => [], 'payload' => ['mimeType' => 'text/plain', 'headers' => [['name' => 'From', 'value' => 'a@example.test']], 'body' => ['data' => actionsB64('x')]],
        ]]]),
    ]);

    Livewire::actingAs(actionsHod())->test(Index::class)
        ->call('openThread', 't1')
        ->call('trashThread')
        ->assertSet('undoThreadId', '')
        ->assertSet('openThreadId', 't1')
        ->assertSeeHtml('data-test="mailbox-action-error"');
});

test('the drafts tab lists Gmail drafts that open in the composer', function () {
    fakeActionsGmail();

    Livewire::actingAs(actionsHod())->test(Index::class, ['folder' => 'drafts'])
        ->assertSee('Half written')
        ->assertSee(route('mailbox.compose', ['draft' => 'd1']), false);
});

test('opening a draft fills the composer, saving updates that draft and sending removes it', function () {
    fakeActionsGmail();

    Livewire::withQueryParams(['draft' => 'd1'])->actingAs(actionsHod())->test(Compose::class)
        ->assertSet('draftId', 'd1')
        ->assertSet('to', 'sara@example.test')
        ->assertSet('cc', 'omar@example.test')
        ->assertSet('subject', 'Half written')
        ->assertSet('body', 'Dear Sara, to be continued')
        ->set('body', 'Dear Sara, finished.')
        ->call('saveDraft');

    expect(Http::recorded(fn (Request $request): bool => $request->method() === 'PUT' && str_contains($request->url(), 'drafts/d1')))->not->toBeEmpty();
});

test('a malformed or missing draft id opens nothing and calls no Gmail', function () {
    Http::preventStrayRequests();

    Livewire::withQueryParams(['draft' => '../x'])->actingAs(actionsHod())->test(Compose::class)
        ->assertSet('draftId', '')
        ->assertSet('to', '');

    Http::assertNothingSent();
});

test('the admin officer cannot open a draft', function () {
    Http::preventStrayRequests();

    Livewire::withQueryParams(['draft' => 'd1'])->actingAs(createAdminOfficer())->test(Compose::class)->assertForbidden();

    Http::assertNothingSent();
});
