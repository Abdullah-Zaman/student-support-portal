<?php

use App\Models\GoogleAccount;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Laravel\Socialite\Contracts\Factory;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\GoogleProvider;

beforeEach(function () {
    createRoles();
    config([
        'services.google.client_id' => 'client-id',
        'services.google.client_secret' => 'client-secret',
        'services.google.redirect' => 'http://localhost/auth/google/callback',
    ]);
});

/**
 * Real Socialite Google provider whose HTTP calls go to a recorded
 * mock instead of Google, so the actual token exchange code runs.
 *
 * @param  array<int, Response>  $responses
 * @param  array<int, array<string, mixed>>  $history
 */
function realGoogleProviderWith(array $responses, array &$history): void
{
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    Socialite::extend('google', fn ($app) => Socialite::buildProvider(GoogleProvider::class, config('services.google'))
        ->setHttpClient(new Client(['handler' => $stack])));
    app(Factory::class)->forgetDrivers();
}

/**
 * @return array<string, string>
 */
function tokenRequestFields(array $history): array
{
    parse_str((string) $history[0]['request']->getBody(), $fields);

    return $fields;
}

test('the mailbox callback sends the PKCE code verifier whose challenge was sent to Google', function () {
    $history = [];
    $hod = createHod();
    $hod->forceFill(['mailbox_enabled' => true])->save();

    realGoogleProviderWith([], $history);
    $location = $this->actingAs($hod)->get(route('google.connect-mailbox'))->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    $session = session()->all();

    realGoogleProviderWith([
        new Response(200, [], json_encode([
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
            'expires_in' => 3599,
            'scope' => 'openid email profile '.GoogleAccount::GMAIL_MODIFY_SCOPE,
        ])),
        new Response(200, [], json_encode(['sub' => 'g-1', 'email' => $hod->email, 'name' => $hod->name])),
    ], $history);

    $this->actingAs($hod)
        ->withSession($session)
        ->get(route('google.callback', ['code' => 'auth-code', 'state' => $query['state']]))
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('gmail_status');

    $fields = tokenRequestFields($history);

    expect($fields)->toHaveKey('code_verifier')
        ->and($fields['code_verifier'])->not->toBe('')
        ->and(rtrim(strtr(base64_encode(hash('sha256', $fields['code_verifier'], true)), '+/', '-_'), '='))->toBe($query['code_challenge'])
        ->and($hod->googleAccount()->first()->hasModifyScope())->toBeTrue();
});

test('a callback with a wrong state never reaches the token exchange', function () {
    $history = [];
    $hod = createHod();
    $hod->forceFill(['mailbox_enabled' => true])->save();

    realGoogleProviderWith([], $history);
    $this->actingAs($hod)->get(route('google.connect-mailbox'))->assertRedirect();
    $session = session()->all();

    realGoogleProviderWith([], $history);
    $this->actingAs($hod)
        ->withSession($session)
        ->get(route('google.callback', ['code' => 'auth-code', 'state' => 'forged-state']))
        ->assertSessionHas('gmail_error');

    expect($history)->toBeEmpty()
        ->and($hod->googleAccount()->exists())->toBeFalse();
});
