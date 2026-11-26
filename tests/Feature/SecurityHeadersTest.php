<?php

use App\Models\GoogleAccount;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;

it('sends the security headers with a nonce on portal pages', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
    $policy = $response->headers->get('Content-Security-Policy');

    expect($policy)
        ->toContain("frame-ancestors 'none'")
        ->toContain("base-uri 'self'")
        ->toContain("form-action 'self'")
        ->toContain("object-src 'none'")
        ->toMatch("/script-src 'self' 'nonce-[A-Za-z0-9+\/=]+' 'unsafe-eval'/");

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
        ->and($response->headers->get('Permissions-Policy'))->toContain('camera=()')
        ->and($response->headers->has('Cache-Control'))->toBeTrue();
});

it('puts the same nonce on the page scripts as in the policy', function () {
    $response = $this->get(route('login'));

    preg_match("/'nonce-([^']+)'/", $response->headers->get('Content-Security-Policy'), $match);

    $response->assertSee('nonce="'.$match[1].'"', false);
});

it('uses the stricter no-store policy on mailbox pages', function () {
    Route::middleware(['web'])->get('/mailbox/probe', fn () => 'ok');

    $response = $this->get('/mailbox/probe');

    expect($response->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'none'")
        ->toContain("base-uri 'none'")
        ->not->toContain('blob:')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('sends HSTS only over HTTPS or in production', function () {
    expect($this->get(route('login'))->headers->has('Strict-Transport-Security'))->toBeFalse();

    $secure = $this->get(str_replace('http://', 'https://', route('login')));

    expect($secure->headers->get('Strict-Transport-Security'))->toContain('max-age=31536000');
});

it('allows Google Fonts as the only external hosts, keeping scripts on the nonce', function () {
    $policy = $this->get(route('login'))->headers->get('Content-Security-Policy');

    expect($policy)
        ->toContain("style-src 'self' 'unsafe-inline' https://fonts.googleapis.com;")
        ->toContain("font-src 'self' https://fonts.gstatic.com;")
        ->not->toContain('bunny')
        ->not->toMatch("/script-src[^;]*'unsafe-inline'/")
        ->not->toMatch('/(script-src|connect-src|img-src|frame-src|default-src)[^;]*https:/')
        ->not->toContain('ws://');

    preg_match_all('#https://[^\s;]+#', $policy, $hosts);
    expect(array_unique($hosts[0]))->toEqualCanonicalizing(['https://fonts.googleapis.com', 'https://fonts.gstatic.com']);
});

it('keeps Google Fonts and every other external host out of the mailbox policy', function () {
    Route::middleware(['web'])->get('/mailbox/probe', fn () => 'ok');

    $policy = $this->get('/mailbox/probe')->headers->get('Content-Security-Policy');

    expect($policy)
        ->toContain("default-src 'none'")
        ->toContain("style-src 'self' 'unsafe-inline';")
        ->toContain("font-src 'self';")
        ->not->toContain('https://');
});

it('sends no-store on authenticated responses including Livewire updates', function () {
    $this->actingAs(User::factory()->create());
    Route::middleware(['web'])->get('/probe-authenticated', fn () => 'ok');

    expect($this->get('/probe-authenticated')->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');

    $update = $this->postJson(Livewire::getUpdateUri(), ['components' => []], ['X-Livewire' => '1']);

    expect($update->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});

it('does not force no-store on guest pages', function () {
    expect($this->get(route('login'))->headers->get('Cache-Control'))->not->toContain('no-store');
});

it('adds upgrade-insecure-requests to both policies in production only', function () {
    Route::middleware(['web'])->get('/mailbox/probe', fn () => 'ok');

    $this->app['env'] = 'local';
    $localPortal = $this->get(route('login'))->headers->get('Content-Security-Policy');

    $this->app['env'] = 'production';
    $portal = $this->get(route('login'))->headers->get('Content-Security-Policy');
    $mailbox = $this->get('/mailbox/probe')->headers->get('Content-Security-Policy');

    expect($localPortal)->not->toContain('upgrade-insecure-requests')
        ->and($portal)->toContain('upgrade-insecure-requests')
        ->and($mailbox)->toContain('upgrade-insecure-requests');
});

it('allows the Vite dev server on localhost only in the local environment', function () {
    $this->app['env'] = 'local';
    $local = $this->get(route('login'))->headers->get('Content-Security-Policy');

    $this->app['env'] = 'production';
    $production = $this->get(route('login'))->headers->get('Content-Security-Policy');

    expect($local)
        ->toContain("script-src 'self'")
        ->toContain('http://localhost:5173 http://localhost:5174')
        ->toContain("connect-src 'self' http://localhost:5173 http://localhost:5174 ws://localhost:5173 ws://localhost:5174")
        ->not->toContain('[::1]')
        ->and($production)->not->toContain('localhost')->not->toContain('ws://');
});

it('allows the Vite dev origins for scripts, styles and sockets locally even when public/hot is missing', function (string $path) {
    $this->app['env'] = 'local';
    $hotBefore = file_exists(public_path('hot')) ? file_get_contents(public_path('hot')) : null;

    $policy = $this->actingAs(createHodWithMailbox())->get(value($path))->headers->get('Content-Security-Policy');

    foreach (['script-src', 'style-src', 'connect-src'] as $directive) {
        expect($policy)->toMatch('/'.$directive.' [^;]*http:\/\/localhost:5173 http:\/\/localhost:5174/');
    }

    expect($policy)->toContain('ws://localhost:5173')
        ->and(file_exists(public_path('hot')) ? file_get_contents(public_path('hot')) : null)->toBe($hotBefore)
        ->and(Vite::hotFile())->not->toBe(public_path('hot'));
})->with(['portal page' => [fn () => route('profile.edit')], 'mailbox page' => [fn () => route('mailbox.compose')]]);

it('never allows the Vite dev origins in production', function () {
    $this->app['env'] = 'production';

    $policy = $this->actingAs(createHodWithMailbox())->get('/mailbox/compose')->headers->get('Content-Security-Policy');
    $portal = $this->get(route('login'))->headers->get('Content-Security-Policy');

    expect($policy)->not->toContain('localhost')->not->toContain('ws://')
        ->and($portal)->not->toContain('localhost')->not->toContain('ws://')->not->toMatch('/style-src[^;]*5173/');
});

function createHodWithMailbox(): User
{
    createRoles();
    $hod = createHod();
    $hod->forceFill(['mailbox_enabled' => true])->save();
    GoogleAccount::factory()->create(['user_id' => $hod->id, 'scopes' => 'openid email profile '.GoogleAccount::GMAIL_MODIFY_SCOPE]);

    return $hod->refresh();
}
