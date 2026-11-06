<?php

use App\Livewire\Mailbox\Index;
use App\Models\GoogleAccount;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    Sleep::fake();
});

function pageHod(): User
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

function fakePageThreads(array $headers = [['name' => 'From', 'value' => 'Dr Ali <ali@superior.edu.pk>'], ['name' => 'Subject', 'value' => 'Budget SECRET-SUBJECT']], array $labels = ['INBOX', 'UNREAD']): void
{
    Http::fake([
        'gmail.googleapis.com/gmail/v1/users/me/threads?*' => Http::response(['threads' => [['id' => 't1']], 'nextPageToken' => 'tok2']),
        'gmail.googleapis.com/gmail/v1/users/me/threads/t1/modify' => Http::response([]),
        'gmail.googleapis.com/gmail/v1/users/me/threads/t1*' => Http::response(['id' => 't1', 'messages' => [[
            'id' => 'm1', 'labelIds' => $labels, 'snippet' => 'hello', 'internalDate' => (string) (now()->getTimestamp() * 1000),
            'payload' => ['headers' => $headers],
        ]]]),
    ]);
}

test('an Admin Officer cannot open the mailbox page', function () {
    $admin = createAdminOfficer();

    $this->actingAs($admin)->get(route('mailbox.index'))->assertForbidden();
});

test('a HOD without the setting cannot open the mailbox page', function () {
    $hod = createHod();

    $this->actingAs($hod)->get(route('mailbox.index'))->assertForbidden();
});

test('the page lists threads from the folder with unread in bold and no-store headers', function () {
    fakePageThreads();

    $response = $this->actingAs(pageHod())->get(route('mailbox.index'))
        ->assertOk()
        ->assertSee('Budget SECRET-SUBJECT')
        ->assertSee('font-bold', false);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('opening a thread marks it read, shows a sandboxed frame and the mismatch banner', function () {
    fakePageThreads([['name' => 'From', 'value' => '"ceo@bank.com" <evil@phish.test>'], ['name' => 'Subject', 'value' => 'Hi']]);

    Livewire::actingAs(pageHod())->test(Index::class)
        ->call('openThread', 't1')
        ->assertSee('sandbox="allow-popups allow-popups-to-escape-sandbox"', false)
        ->assertDontSee('allow-scripts', false)
        ->assertDontSee('allow-same-origin', false)
        ->assertSeeHtml('data-test="mailbox-mismatch-banner"')
        ->assertSeeHtml('data-test="mailbox-load-images"');

    Http::assertSent(fn ($request) => str_ends_with($request->url(), 'threads/t1/modify') && $request['removeLabelIds'] === ['UNREAD']);
});

test('tampering with locked Gmail ids from the browser is rejected', function () {
    fakePageThreads();

    expect(fn () => Livewire::actingAs(pageHod())->test(Index::class)->set('openThreadId', '../../evil'))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    Livewire::actingAs(pageHod())->test(Index::class)
        ->call('openThread', '../../evil')
        ->assertSet('openThreadId', '');
});

test('every action re-checks the policy once the mailbox is switched off', function () {
    fakePageThreads();
    $hod = pageHod();

    $component = Livewire::actingAs($hod)->test(Index::class);
    $hod->forceFill(['mailbox_enabled' => false])->save();

    $component->call('openThread', 't1')->assertForbidden();
});

test('page tokens only move forward to the token Gmail gave', function () {
    fakePageThreads();

    Livewire::actingAs(pageHod())->test(Index::class)
        ->call('nextPage', 'forged')
        ->assertSet('pageToken', '')
        ->call('nextPage', 'tok2')
        ->assertSet('pageToken', 'tok2')
        ->call('previousPage')
        ->assertSet('pageToken', '');
});

test('Gmail answers map to clear states', function (int $status, string $marker) {
    Http::fake(['gmail.googleapis.com/*' => Http::response([], $status)]);

    Livewire::actingAs(pageHod())->test(Index::class)->assertSeeHtml('data-test="'.$marker.'"');
})->with([
    'rate limit' => [429, 'mailbox-state-rate-limit'],
    'outage' => [500, 'mailbox-state-outage'],
]);

test('a revoked Gmail connection shows the reconnect state', function () {
    $hod = pageHod();
    $hod->googleAccount()->update(['needs_reconnect' => true]);

    Livewire::actingAs($hod)->test(Index::class)->assertSeeHtml('data-test="mailbox-state-reconnect"');
});

test('an empty folder shows the empty state', function () {
    Http::fake(['gmail.googleapis.com/*' => Http::response([])]);

    Livewire::actingAs(pageHod())->test(Index::class)->assertSeeHtml('data-test="mailbox-empty"');
});

test('mail content is never kept in the snapshot, database or cache', function () {
    fakePageThreads();
    config(['cache.default' => 'array']);

    $component = Livewire::actingAs(pageHod())->test(Index::class)->call('openThread', 't1');

    expect(json_encode($component->snapshot))->not->toContain('SECRET-SUBJECT')->not->toContain('ali@superior.edu.pk')
        ->and(json_encode(DB::table('jobs')->get()))->not->toContain('SECRET-SUBJECT')
        ->and(json_encode(Cache::getStore()))->not->toContain('SECRET-SUBJECT');
});

test('the list takes two rounds of Gmail calls and one token lookup, however many threads', function () {
    $hod = pageHod();
    $hod->googleAccount->update(['access_token' => 'stale', 'token_expires_at' => now()->subHour()]);
    $ids = array_map(fn (int $n): string => 'th'.$n, range(1, 20));

    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'fresh', 'expires_in' => 3600]),
        'gmail.googleapis.com/gmail/v1/users/me/threads?*' => Http::response(['threads' => array_map(fn (string $id): array => ['id' => $id], $ids)]),
        'gmail.googleapis.com/gmail/v1/users/me/threads/*' => Http::response(['id' => 'x', 'messages' => [[
            'id' => 'm', 'labelIds' => ['INBOX'], 'snippet' => 's', 'internalDate' => (string) (now()->getTimestamp() * 1000),
            'payload' => ['headers' => [['name' => 'Subject', 'value' => 'Hello']]],
        ]]]),
    ]);

    DB::enableQueryLog();

    Livewire::actingAs($hod)->test(Index::class)->assertSee('Hello');

    $accountLookups = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'from `google_accounts` where `google_accounts`.`user_id`'))->count();

    expect(Http::recorded(fn ($request) => str_contains($request->url(), 'oauth2.googleapis.com/token')))->toHaveCount(1)
        ->and(Http::recorded(fn ($request) => str_contains($request->url(), '/threads?')))->toHaveCount(1)
        ->and(Http::recorded(fn ($request) => str_contains($request->url(), '/threads/th')))->toHaveCount(20)
        ->and($accountLookups)->toBeLessThanOrEqual(2);
});

test('threads that fail to load are skipped while the rest are shown', function () {
    $ok = ['id' => 'x', 'messages' => [['id' => 'm', 'labelIds' => ['INBOX'], 'snippet' => 's', 'internalDate' => '1700000000000', 'payload' => ['headers' => [['name' => 'Subject', 'value' => 'Loaded one']]]]]];

    Http::fake([
        'gmail.googleapis.com/gmail/v1/users/me/threads?*' => Http::response(['threads' => [['id' => 'a'], ['id' => 'b']]]),
        'gmail.googleapis.com/gmail/v1/users/me/threads/a*' => Http::response($ok),
        'gmail.googleapis.com/gmail/v1/users/me/threads/b*' => Http::response([], 500),
    ]);

    Livewire::actingAs(pageHod())->test(Index::class)->assertSee('Loaded one')->assertDontSeeHtml('data-test="mailbox-state-outage"');
});

test('when every thread fails to load the outage state shows, not an error page', function () {
    Http::fake([
        'gmail.googleapis.com/gmail/v1/users/me/threads?*' => Http::response(['threads' => [['id' => 'a']]]),
        'gmail.googleapis.com/gmail/v1/users/me/threads/a*' => Http::response([], 500),
    ]);

    Livewire::actingAs(pageHod())->test(Index::class)->assertSeeHtml('data-test="mailbox-state-outage"');
});
