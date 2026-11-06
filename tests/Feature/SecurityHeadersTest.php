<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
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

it('allows no external hosts and only inline styles, keeping scripts on the nonce', function () {
    $policy = $this->get(route('login'))->headers->get('Content-Security-Policy');

    expect($policy)
        ->toContain("style-src 'self' 'unsafe-inline';")
        ->toContain("font-src 'self';")
        ->not->toContain('bunny')
        ->not->toContain('https://')
        ->not->toMatch("/script-src[^;]*'unsafe-inline'/")
        ->not->toContain('ws://');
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
