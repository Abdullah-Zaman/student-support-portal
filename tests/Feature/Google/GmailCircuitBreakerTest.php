<?php

use App\Enums\AlertType;
use App\Models\GoogleAccount;
use App\Models\SystemAlert;
use App\Models\User;
use App\Support\Gmail\GmailCircuitBreaker;
use App\Support\Gmail\GmailTemporarilyUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

function breakerAccount(): GoogleAccount
{
    return GoogleAccount::factory()->create(['user_id' => User::factory()->create()->id]);
}

test('three failures within two minutes pause the account and record a warning', function () {
    $account = breakerAccount();
    $breaker = app(GmailCircuitBreaker::class);

    foreach (range(1, 3) as $ignored) {
        try {
            $breaker->guard($account, fn () => throw new ConnectionException('timeout'));
        } catch (ConnectionException) {
        }
    }

    expect(fn () => $breaker->assertClosed($account))->toThrow(GmailTemporarilyUnavailable::class);
    expect(SystemAlert::query()->where('type', AlertType::GmailPaused->value)->count())->toBe(1);
});

test('a paused account makes no Gmail call and other accounts are unaffected', function () {
    $account = breakerAccount();
    $other = breakerAccount();
    $breaker = app(GmailCircuitBreaker::class);

    foreach (range(1, 3) as $ignored) {
        $breaker->recordFailure($account);
    }

    Http::fake(['gmail.googleapis.com/*' => Http::response([])]);

    expect(fn () => $breaker->guard($account, fn () => Http::get('https://gmail.googleapis.com/x')))
        ->toThrow(GmailTemporarilyUnavailable::class, 'Gmail is temporarily unavailable, try again shortly');
    Http::assertNothingSent();

    expect($breaker->guard($other, fn () => Http::get('https://gmail.googleapis.com/x'))->successful())->toBeTrue();
});

test('the pause ends after five minutes', function () {
    $account = breakerAccount();
    $breaker = app(GmailCircuitBreaker::class);

    foreach (range(1, 3) as $ignored) {
        $breaker->recordFailure($account);
    }

    $this->travel(6)->minutes();

    expect(fn () => $breaker->assertClosed($account))->not->toThrow(GmailTemporarilyUnavailable::class);
});
