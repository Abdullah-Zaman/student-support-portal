<?php

namespace App\Support\Gmail;

use App\Models\GoogleAccount;
use App\Models\StudentMailSender;
use Illuminate\Support\Facades\Http;

/**
 * A usable access token for a connected Gmail: the stored one while it is
 * still fresh, otherwise a new one from the refresh token. If Google
 * refuses the refresh token (invalid_grant), the account is marked as
 * needing a reconnect.
 */
class GmailAccessToken
{
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    /**
     * @throws GmailNotConnected when Google refuses the refresh token
     */
    public function for(GoogleAccount|StudentMailSender $account, bool $forceRefresh = false): string
    {
        app(GmailCircuitBreaker::class)->assertClosed($account);

        if (! $forceRefresh && $account->hasFreshAccessToken()) {
            return (string) $account->access_token;
        }

        $response = app(GmailCircuitBreaker::class)->guard($account, fn () => Http::asForm()->timeout(10)->post(self::TOKEN_URL, [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'refresh_token' => $account->refresh_token,
            'grant_type' => 'refresh_token',
        ]));

        if (in_array($response->status(), [400, 401], true)) {
            $account->update(['needs_reconnect' => true]);

            throw GmailNotConnected::reconnectRequired();
        }

        GmailRequestException::throwIfFailed($response);

        $account->update([
            'access_token' => $response->json('access_token'),
            'token_expires_at' => now()->addSeconds((int) $response->json('expires_in', 3600)),
        ]);

        return (string) $account->access_token;
    }
}
