<?php

use App\Models\GoogleAccount;
use App\Models\User;
use App\Notifications\UnusualMailboxSending;
use App\Support\Gmail\GmailNotConnected;
use App\Support\Gmail\MailboxClient;
use App\Support\Gmail\MailboxSendBlocked;
use App\Support\Gmail\MailboxSendNeedsConfirmation;
use App\Support\Mailbox\ActionThrottle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    createRoles();
    config(['mail.always_to' => null, 'mail.students_to' => null]);
});

/**
 * An HOD with the mailbox on and a connected mailbox token.
 */
function mailboxHod(): User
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

/**
 * @param  array<int, string>  $to
 */
function mailTo(array $to): Email
{
    return (new Email)->to(...$to)->subject('Hello')->text('Body');
}

test('the client refuses a user without the mailbox, an admin officer included', function () {
    Http::preventStrayRequests();
    $client = app(MailboxClient::class);

    expect(fn () => $client->get(createHod(), 'messages'))->toThrow(AuthorizationException::class)
        ->and(fn () => $client->get(createAdminOfficer(), 'messages'))->toThrow(AuthorizationException::class)
        ->and(fn () => $client->send(createAdminOfficer(), mailTo(['a@example.test'])))->toThrow(AuthorizationException::class);
});

test('the client needs the mailbox token, not just a send token', function () {
    $hod = createHod();
    $hod->forceFill(['mailbox_enabled' => true])->save();
    GoogleAccount::factory()->create(['user_id' => $hod->id]);

    expect(fn () => app(MailboxClient::class)->get($hod->refresh(), 'messages'))->toThrow(GmailNotConnected::class);
});

test('a read uses the user\'s own token', function () {
    Http::fake(['gmail.googleapis.com/*' => Http::response(['messages' => []])]);
    $hod = mailboxHod();
    $token = $hod->googleAccount->access_token;

    app(MailboxClient::class)->get($hod, 'messages', ['maxResults' => 5]);

    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer '.$token)
        && str_starts_with($request->url(), 'https://gmail.googleapis.com/gmail/v1/users/me/messages'));
});

test('rate-limited reads are retried with backoff and jitter', function () {
    Sleep::fake();
    Http::fake(['gmail.googleapis.com/*' => Http::sequence()
        ->push(['error' => 'rate'], 429)
        ->push(['error' => ['errors' => [['reason' => 'userRateLimitExceeded']]]], 403)
        ->push(['messages' => []], 200)]);

    $response = app(MailboxClient::class)->get(mailboxHod(), 'messages');

    expect($response->successful())->toBeTrue();
    Http::assertSentCount(3);
    Sleep::assertSleptTimes(2);
});

test('a rate limit that never clears ends in an error after the retries', function () {
    Sleep::fake();
    Http::fake(['gmail.googleapis.com/*' => Http::response([], 429)]);

    expect(fn () => app(MailboxClient::class)->get(mailboxHod(), 'messages'))->toThrow(RequestException::class);
    Http::assertSentCount((int) config('mailbox.retry.max_attempts'));
});

test('an ordinary 403 is not retried', function () {
    Sleep::fake();
    Http::fake(['gmail.googleapis.com/*' => Http::response(['error' => 'insufficientPermissions'], 403)]);

    expect(fn () => app(MailboxClient::class)->get(mailboxHod(), 'messages'))->toThrow(RequestException::class);
    Http::assertSentCount(1);
});

test('a send goes out through Gmail and counts against the limits', function () {
    fakeGmailApi();

    $sent = app(MailboxClient::class)->send($hod = mailboxHod(), mailTo(['a@example.test']));

    expect($sent->id)->not->toBe('')
        ->and(RateLimiter::attempts('mailbox-send-hour:'.$hod->id))->toBe(1);
});

test('more recipients than the cap are refused and nothing is sent', function () {
    Http::preventStrayRequests();
    $to = array_map(fn (int $i) => "r{$i}@example.test", range(1, 21));

    expect(fn () => app(MailboxClient::class)->send(mailboxHod(), mailTo($to), confirmed: true))
        ->toThrow(MailboxSendBlocked::class);
});

test('many recipients need a confirmation', function () {
    fakeGmailApi();
    $to = array_map(fn (int $i) => "r{$i}@example.test", range(1, 6));
    $hod = mailboxHod();

    expect(fn () => app(MailboxClient::class)->send($hod, mailTo($to)))->toThrow(MailboxSendNeedsConfirmation::class);
    Http::assertNothingSent();

    app(MailboxClient::class)->send($hod, mailTo($to), confirmed: true);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'messages/send'));
});

test('the hourly sending limit blocks further sends and alerts the super admins with counts only', function () {
    Notification::fake();
    fakeGmailApi();
    config(['mailbox.send.per_hour' => 2, 'mailbox.send.alert_per_hour' => 99]);
    $superAdmin = createSuperAdmin();
    $hod = mailboxHod();
    $client = app(MailboxClient::class);

    $client->send($hod, mailTo(['a@example.test']));
    $client->send($hod, mailTo(['b@example.test']));

    expect(fn () => $client->send($hod, mailTo(['c@example.test'])))->toThrow(MailboxSendBlocked::class)
        ->and(fn () => $client->send($hod, mailTo(['d@example.test'])))->toThrow(MailboxSendBlocked::class);

    Notification::assertSentToTimes($superAdmin, UnusualMailboxSending::class, 1);
    Notification::assertSentTo($superAdmin, UnusualMailboxSending::class, function (UnusualMailboxSending $notification) use ($superAdmin) {
        $payload = json_encode($notification->toArray($superAdmin));

        return $notification->sentLastHour === 2 && $notification->limitReached
            && ! str_contains((string) $payload, 'example.test');
    });
});

test('heavy sending alerts the super admins once an hour even below the limit', function () {
    Notification::fake();
    fakeGmailApi();
    config(['mailbox.send.alert_per_hour' => 2]);
    $superAdmin = createSuperAdmin();
    $hod = mailboxHod();

    foreach (['a', 'b', 'c'] as $name) {
        app(MailboxClient::class)->send($hod, mailTo(["{$name}@example.test"]));
    }

    Notification::assertSentToTimes($superAdmin, UnusualMailboxSending::class, 1);
});

test('tokens are encrypted at rest', function () {
    $hod = mailboxHod();
    $raw = DB::table('google_accounts')->where('user_id', $hod->id)->first();

    expect($raw->access_token)->not->toBe($hod->googleAccount->access_token)
        ->and($raw->refresh_token)->not->toBe($hod->googleAccount->refresh_token)
        ->and(json_encode($hod->googleAccount->toArray()))->not->toContain($hod->googleAccount->refresh_token);
});

describe('connecting the mailbox', function () {
    function fakeMailboxCallback(string $email, array $scopes): void
    {
        Socialite::fake('google', GoogleUser::fake([
            'id' => 'google-123',
            'name' => 'Staff',
            'email' => $email,
            'token' => 'access-token',
            'refreshToken' => 'refresh-token-xyz',
            'expiresIn' => 3599,
            'approvedScopes' => $scopes,
        ]));
    }

    test('the connect redirect asks only for the mailbox scope, with PKCE and state', function () {
        config([
            'services.google.client_id' => 'client-id',
            'services.google.client_secret' => 'client-secret',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);
        $hod = mailboxHod();

        $location = $this->actingAs($hod)->get(route('google.connect-mailbox'))->assertRedirect()->headers->get('Location');

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        expect(explode(' ', $query['scope']))->toContain(GoogleAccount::GMAIL_MODIFY_SCOPE)
            ->and(explode(' ', $query['scope']))->not->toContain(GoogleAccount::GMAIL_SEND_SCOPE)
            ->and($query['code_challenge_method'])->toBe('S256')
            ->and($query)->toHaveKeys(['state', 'code_challenge'])
            ->and($query['include_granted_scopes'])->toBe('true');
    });

    test('the connect route is forbidden without the mailbox', function (string $kind) {
        $user = match ($kind) {
            'admin' => createAdminOfficer(),
            'hod off' => createHod(),
            'student' => createStudentUser(),
        };

        $this->actingAs($user)->get(route('google.connect-mailbox'))->assertForbidden();
    })->with(['admin', 'hod off', 'student']);

    test('a matching Google account is connected and the token is stored with the mailbox scope', function () {
        $hod = createHod();
        $hod->forceFill(['mailbox_enabled' => true])->save();
        fakeMailboxCallback($hod->email, ['openid', 'email', 'profile', GoogleAccount::GMAIL_MODIFY_SCOPE]);

        $this->actingAs($hod)
            ->withSession(['google_oauth_intent' => 'mailbox'])
            ->get(route('google.callback'))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('gmail_status');

        expect($hod->googleAccount()->first()->hasModifyScope())->toBeTrue();
    });

    test('a different Google account is refused and its token revoked, even in local testing', function () {
        fakeGmailApi();
        config(['google.allow_email_mismatch' => true]);
        $hod = createHod();
        $hod->forceFill(['mailbox_enabled' => true])->save();
        fakeMailboxCallback('someone.else@gmail.com', ['openid', 'email', 'profile', GoogleAccount::GMAIL_MODIFY_SCOPE]);

        $this->actingAs($hod)
            ->withSession(['google_oauth_intent' => 'mailbox'])
            ->get(route('google.callback'))
            ->assertSessionHas('gmail_error');

        expect($hod->googleAccount()->exists())->toBeFalse();
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'revoke'));
    });

    test('a grant without the mailbox scope is refused', function () {
        fakeGmailApi();
        $hod = createHod();
        $hod->forceFill(['mailbox_enabled' => true])->save();
        fakeMailboxCallback($hod->email, ['openid', 'email', 'profile', GoogleAccount::GMAIL_SEND_SCOPE]);

        $this->actingAs($hod)
            ->withSession(['google_oauth_intent' => 'mailbox'])
            ->get(route('google.callback'))
            ->assertSessionHas('gmail_error');

        expect($hod->googleAccount()->exists())->toBeFalse();
    });
});

test('a failed send gives its slot back', function () {
    Http::fake(['*' => Http::response(['error' => 'boom'], 500)]);
    $hod = mailboxHod();

    expect(fn () => app(MailboxClient::class)->send($hod, mailTo(['a@example.test'])))->toThrow(RequestException::class)
        ->and(RateLimiter::attempts('mailbox-send-hour:'.$hod->id))->toBe(0);
});

test('the client refuses paths outside the mailbox resources', function () {
    Http::fake();
    $hod = mailboxHod();

    expect(fn () => app(MailboxClient::class)->get($hod, '../settings/filters'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(MailboxClient::class)->get($hod, "messages/abc\n"))->toThrow(AuthorizationException::class);
    Http::assertNothingSent();
});

test('the daily recipient budget stops further sends and is given back when a draft is undone', function () {
    fakeGmailApi();
    config(['mailbox.send.recipients_per_day' => 3]);
    $hod = mailboxHod();
    $client = app(MailboxClient::class);

    $client->send($hod, mailTo(['a@example.test', 'b@example.test']));

    expect(fn () => $client->send($hod, mailTo(['c@example.test', 'd@example.test'])))->toThrow(MailboxSendBlocked::class);

    $client->send($hod, mailTo(['c@example.test']));
    expect(RateLimiter::attempts('mailbox-recipients-day:'.$hod->id))->toBe(3);
});

test('queued drafts are capped, and settling one frees its place and recipients', function () {
    Http::fake(['gmail.googleapis.com/upload/gmail/v1/users/me/drafts*' => Http::response(['id' => 'd1'])]);
    fakeGmailApi();
    config(['mailbox.send.max_pending' => 1]);
    $hod = mailboxHod();
    $client = app(MailboxClient::class);

    $client->createDraftToSend($hod, mailTo(['a@example.test']));

    expect(fn () => $client->createDraftToSend($hod, mailTo(['b@example.test'])))->toThrow(MailboxSendBlocked::class);

    $client->settleDraft($hod, 'd1', false);

    expect(RateLimiter::attempts('mailbox-recipients-day:'.$hod->id))->toBe(0);
    $client->createDraftToSend($hod, mailTo(['b@example.test']));
});

test('the per-user action throttle is generous but finite', function () {
    $hod = mailboxHod();
    config(['mailbox.throttle.actions_per_minute' => 2]);

    ActionThrottle::hit($hod);
    ActionThrottle::hit($hod);

    expect(fn () => ActionThrottle::hit($hod))->toThrow(HttpException::class);
});
