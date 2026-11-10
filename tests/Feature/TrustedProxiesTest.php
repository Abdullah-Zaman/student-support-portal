<?php

use App\Providers\AppServiceProvider;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/_test/client-ip', fn () => request()->ip())->middleware('web');
});

afterEach(function () {
    TrustProxies::flushState();
});

it('uses the forwarded client IP only when the request comes from a trusted proxy', function () {
    config(['app.trusted_proxies' => ['203.0.113.0/24']]);
    (new AppServiceProvider(app()))->configureTrustedProxies();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->get('/_test/client-ip', ['X-Forwarded-For' => '198.51.100.7'])
        ->assertSee('198.51.100.7');

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.99'])
        ->get('/_test/client-ip', ['X-Forwarded-For' => '198.51.100.7'])
        ->assertSee('192.0.2.99')
        ->assertDontSee('198.51.100.7');
});

it('never trusts a wildcard and trusts nothing by default', function () {
    expect(config('app.trusted_proxies'))->toBe([]);

    config(['app.trusted_proxies' => ['*']]);
    (new AppServiceProvider(app()))->configureTrustedProxies();

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.99'])
        ->get('/_test/client-ip', ['X-Forwarded-For' => '198.51.100.7'])
        ->assertSee('192.0.2.99');
});
