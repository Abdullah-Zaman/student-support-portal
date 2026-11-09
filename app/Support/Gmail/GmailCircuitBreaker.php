<?php

namespace App\Support\Gmail;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\GoogleAccount;
use App\Models\StudentMailSender;
use App\Support\Monitoring\Alerts;
use App\Support\Monitoring\WindowCounter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Stops calling Gmail for one account after repeated failures, so users
 * get a quick message instead of waiting for timeouts. Three failed calls
 * (unreachable or a 5xx) within two minutes pause that account for
 * five minutes; queued sends retry after the pause.
 */
class GmailCircuitBreaker
{
    public const FAILURE_LIMIT = 3;

    public const FAILURE_WINDOW_MINUTES = 2;

    public const PAUSE_MINUTES = 5;

    /**
     * @throws GmailTemporarilyUnavailable while the account is paused
     */
    public function assertClosed(GoogleAccount|StudentMailSender $account): void
    {
        $until = Cache::get($this->pausedKey($account));

        if (is_int($until) && $until > time()) {
            throw new GmailTemporarilyUnavailable($until - time());
        }
    }

    /**
     * Runs one Gmail call and counts its outcome for the account.
     *
     * @param  callable(): Response  $call
     *
     * @throws GmailTemporarilyUnavailable while the account is paused
     * @throws ConnectionException when Google cannot be reached
     */
    public function guard(GoogleAccount|StudentMailSender $account, callable $call): Response
    {
        $this->assertClosed($account);

        try {
            $response = $call();
        } catch (ConnectionException $exception) {
            $this->recordFailure($account);

            throw $exception;
        }

        if ($response->serverError()) {
            $this->recordFailure($account);
        } else {
            Cache::forget('monitoring:counter:'.$this->failuresKey($account));
        }

        return $response;
    }

    public function recordFailure(GoogleAccount|StudentMailSender $account): void
    {
        $failures = WindowCounter::hit($this->failuresKey($account), self::FAILURE_WINDOW_MINUTES);

        if ($failures < self::FAILURE_LIMIT) {
            return;
        }

        Cache::put($this->pausedKey($account), time() + self::PAUSE_MINUTES * 60, now()->addMinutes(self::PAUSE_MINUTES));
        Cache::forget('monitoring:counter:'.$this->failuresKey($account));

        Alerts::raise(
            AlertType::GmailPaused,
            AlertSeverity::Warning,
            $this->subject($account),
            'Gmail calls were paused for '.self::PAUSE_MINUTES.' minutes after '.self::FAILURE_LIMIT.' failures within '.self::FAILURE_WINDOW_MINUTES.' minutes.',
        );
    }

    private function subject(GoogleAccount|StudentMailSender $account): string
    {
        return ($account instanceof GoogleAccount ? 'staff-' : 'sender-').$account->getKey();
    }

    private function failuresKey(GoogleAccount|StudentMailSender $account): string
    {
        return 'gmail-breaker:failures:'.$this->subject($account);
    }

    private function pausedKey(GoogleAccount|StudentMailSender $account): string
    {
        return 'gmail-breaker:paused:'.$this->subject($account);
    }
}
