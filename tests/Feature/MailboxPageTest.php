<?php

use App\Livewire\Mailbox\Index;
use App\Models\GoogleAccount;
use App\Models\User;
use App\Support\Mailbox\QuotedTextSplitter;
use App\Support\Mailbox\SimpleEmailBody;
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
        ->assertSeeHtml('data-test="mailbox-mismatch-banner"')
        ->assertDontSeeHtml('data-test="mailbox-load-images"');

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

function b64(string $text): string
{
    return rtrim(strtr(base64_encode($text), '+/', '-_'), '=');
}

function fakeFullThread(array $parts, array $headers = [], string $labels = 'INBOX'): void
{
    Http::fake([
        'gmail.googleapis.com/gmail/v1/users/me/threads?*' => Http::response(['threads' => []]),
        'gmail.googleapis.com/gmail/v1/users/me/threads/t1/modify' => Http::response([]),
        'gmail.googleapis.com/gmail/v1/users/me/threads/t1*' => Http::response(['id' => 't1', 'messages' => [[
            'id' => 'm1', 'labelIds' => [$labels], 'snippet' => 'first line &amp; more', 'internalDate' => (string) ((now()->getTimestamp() - 3600) * 1000),
            'payload' => [
                'mimeType' => 'multipart/alternative',
                'headers' => array_merge([
                    ['name' => 'From', 'value' => 'Dr Ali <ali@example.test>'],
                    ['name' => 'To', 'value' => 'Hod <hod@superior.edu.pk>, Sara Khan <sara@example.test>'],
                    ['name' => 'Cc', 'value' => 'omar@example.test'],
                    ['name' => 'Subject', 'value' => 'Budget'],
                ], $headers),
                'parts' => $parts,
            ],
        ]]]),
    ]);
}

test('a plain-text email shows inline as escaped text with the quoted history behind a toggle', function () {
    $text = 'Hello <script>alert(1)</script>
See you.

On Mon, 3 Nov 2026 at 9:00 AM, Sara <sara@example.test> wrote:
> OLD-QUOTED-LINE';
    fakeFullThread([['mimeType' => 'text/plain', 'body' => ['data' => b64($text)]]]);

    $hod = pageHod();
    $hod->googleAccount->update(['google_email' => 'hod@superior.edu.pk']);

    $component = Livewire::actingAs($hod)->test(Index::class)->call('openThread', 't1')
        ->assertSeeHtml('data-test="mailbox-text-body"')
        ->assertDontSeeHtml('data-test="mailbox-body-frame"')
        ->assertDontSeeHtml('<script>alert(1)</script>')
        ->assertSee('Hello &lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertSeeHtml('data-test="mailbox-quoted-toggle"')
        ->assertSee('OLD-QUOTED-LINE')
        ->assertSee('first line & more')
        ->assertSee('to me, Sara Khan')
        ->assertSee('(1 hour ago)')
        ->assertSeeHtml('data-test="mailbox-thread-reply-all"');

    expect($component->html())->toContain('mode=reply&amp;message=m1')->toContain('mode=forward&amp;message=m1')
        ->and(json_encode($component->snapshot))->not->toContain('OLD-QUOTED-LINE')->not->toContain('Sara Khan');
});

test('an HTML email stays in the sandboxed frame and shows Load images only when it has remote images', function (string $html, bool $hasImages) {
    fakeFullThread([['mimeType' => 'text/plain', 'body' => ['data' => b64('plain')]], ['mimeType' => 'text/html', 'body' => ['data' => b64($html)]]]);

    $component = Livewire::actingAs(pageHod())->test(Index::class)->call('openThread', 't1')
        ->assertSeeHtml('data-test="mailbox-body-frame"')
        ->assertSee('sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox"', false)
        ->assertDontSee('allow-same-origin', false)
        ->assertDontSeeHtml('data-test="mailbox-text-body"');

    $hasImages
        ? $component->assertSeeHtml('data-test="mailbox-load-images"')
        : $component->assertDontSeeHtml('data-test="mailbox-load-images"');
})->with([
    'with a remote image' => ['<p>Hi</p><img src="https://tracker.example.test/p.png">', true],
    'a table layout without images' => ['<table><tr><td>Hi there</td></tr></table>', false],
]);

test('a sender who is a portal user gets their initials as a round avatar', function () {
    fakeFullThread([['mimeType' => 'text/plain', 'body' => ['data' => b64('hi')]]]);
    User::factory()->create(['email' => 'ali@example.test', 'name' => 'Ali Raza']);

    Livewire::actingAs(pageHod())->test(Index::class)->call('openThread', 't1')
        ->assertSee('AR')
        ->assertSeeHtml('rounded-full');
});

test('quoted text is split off at the first quote marker', function () {
    expect(QuotedTextSplitter::split('Thanks

> old'))->toBe(['visible' => 'Thanks', 'quoted' => '> old'])
        ->and(QuotedTextSplitter::split('No quote here'))->toBe(['visible' => 'No quote here', 'quoted' => ''])
        ->and(QuotedTextSplitter::split('Fine
-----Original Message-----
Old'))->toBe(['visible' => 'Fine', 'quoted' => '-----Original Message-----
Old']);
});

test('a simple HTML email shows inline at natural height with its quoted history behind a toggle, and its links go through the link page', function () {
    $html = '<div dir="ltr">yes i am good <a href="https://example.test/x">link</a><br></div><br>'
        .'<div class="gmail_quote gmail_quote_container"><div dir="ltr" class="gmail_attr">On Fri, Nov 6, 2026 at 4:51 PM Dr Ali wrote:<br></div>'
        .'<blockquote class="gmail_quote" style="margin:0px 0px 0px 0.8ex"><div dir="ltr">OLD-HTML-QUOTE</div></blockquote></div>';
    fakeFullThread([['mimeType' => 'text/plain', 'body' => ['data' => b64('yes')]], ['mimeType' => 'text/html', 'body' => ['data' => b64($html)]]]);

    $component = Livewire::actingAs(pageHod())->test(Index::class)->call('openThread', 't1')
        ->assertSeeHtml('data-test="mailbox-inline-body"')
        ->assertDontSeeHtml('data-test="mailbox-body-frame"')
        ->assertDontSeeHtml('data-test="mailbox-load-images"')
        ->assertSeeHtml('data-test="mailbox-quoted-toggle"')
        ->assertSee('yes i am good')
        ->assertSee('OLD-HTML-QUOTE');

    $content = $component->html();
    [$visible] = explode('data-test="mailbox-quoted-text"', explode('data-test="mailbox-inline-body"', $content)[1]);

    expect($visible)->not->toContain('OLD-HTML-QUOTE')->toContain('mailbox/link')->not->toContain('https://example.test/x')
        ->and($visible)->not->toContain('style=')->not->toContain('class="gmail');
});

test('rich HTML never goes inline', function (string $html) {
    expect(SimpleEmailBody::from($html))->toBeNull();
})->with([
    'table' => ['<table><tr><td>x</td></tr></table>'],
    'style block' => ['<style>p{color:red}</style><p>x</p>'],
    'image' => ['<p>x</p><img src="data:image/png;base64,AAAA">'],
    'font' => ['<font color="red">x</font>'],
]);

test('simple email bodies lose every attribute except link targets', function () {
    $result = SimpleEmailBody::from('<div class="x" style="color:red" onclick="y()" id="z"><a href="/mailbox/link?u=1" target="_blank" rel="noopener" data-x="1">hi</a></div>');

    expect($result['visible'])->toBe('<div><a href="/mailbox/link?u=1" target="_blank" rel="noopener">hi</a></div>');
});

test('a message that is only a quote is not hidden entirely', function () {
    $result = SimpleEmailBody::from('<blockquote>all quoted</blockquote>');

    expect($result['visible'])->toContain('all quoted')->and($result['quoted'])->toBe('');
});

test('starring a message is synced to Gmail, checked and policy protected', function () {
    fakeFullThread([['mimeType' => 'text/plain', 'body' => ['data' => b64('hi')]]]);
    Http::fake(['gmail.googleapis.com/gmail/v1/users/me/messages/m1/modify' => Http::response([])]);
    $hod = pageHod();

    Livewire::actingAs($hod)->test(Index::class)
        ->call('setStar', 'm1', true)->assertReturned(true)
        ->call('setStar', '../x', true)->assertReturned(false);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), 'messages/m1/modify') && $request['addLabelIds'] === ['STARRED']);

    $component = Livewire::actingAs($hod)->test(Index::class);
    $hod->forceFill(['mailbox_enabled' => false])->save();
    $component->call('setStar', 'm1', true)->assertForbidden();
});

test('a tampered folder falls back to the inbox instead of failing', function () {
    fakePageThreads([['name' => 'Subject', 'value' => 'Hi']]);

    Livewire::actingAs(pageHod())->test(Index::class)
        ->set('folder', 'nonsense')
        ->assertSet('folder', 'inbox')
        ->assertOk();
});
