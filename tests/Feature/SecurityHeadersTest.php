<?php

use Illuminate\Support\Facades\Route;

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
