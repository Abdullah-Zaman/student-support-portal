<?php

use Illuminate\Support\Arr;

/**
 * Loads config/view.php as it would be read with the given APP_ENV.
 *
 * @return array<string, mixed>
 */
function viewConfigFor(string $environment): array
{
    $original = [$_SERVER['APP_ENV'] ?? null, $_ENV['APP_ENV'] ?? null, getenv('APP_ENV')];
    $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = $environment;
    putenv("APP_ENV={$environment}");

    try {
        return require config_path('view.php');
    } finally {
        [$server, $env, $process] = $original;
        $server === null ? Arr::forget($_SERVER, 'APP_ENV') : $_SERVER['APP_ENV'] = $server;
        $env === null ? Arr::forget($_ENV, 'APP_ENV') : $_ENV['APP_ENV'] = $env;
        putenv($process === false ? 'APP_ENV' : "APP_ENV={$process}");
    }
}

test('production never re-checks compiled view timestamps, so it never touches compiled files it may not own', function () {
    expect(viewConfigFor('production')['check_cache_timestamps'])->toBeFalse();
});

test('other environments re-check timestamps so edited views recompile', function () {
    expect(viewConfigFor('local')['check_cache_timestamps'])->toBeTrue();
});
