<?php

namespace App\Support\Gmail;

use App\Models\GoogleAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Read-only access to one staff member's own Gmail (gmail.readonly): the
 * few calls the reply sync needs, with the access token refreshed on
 * demand. The portal never changes or deletes anything in the mailbox.
 */
class GmailMailbox
{
    public const BASE_URL = 'https://gmail.googleapis.com/gmail/v1/users/me/';

    public function __construct(private GmailAccessToken $tokens) {}

    /**
     * Message ids (and their thread ids) matching a Gmail search, newest
     * first, across at most $maxPages pages of 100.
     *
     * @return array<int, array{id: string, threadId: string}>
     *
     * @throws GmailNotConnected
     * @throws RequestException
     * @throws ConnectionException
     */
    public function search(GoogleAccount $account, string $query, int $maxPages = 5): array
    {
        $found = [];
        $pageToken = null;

        for ($page = 0; $page < $maxPages; $page++) {
            $json = $this->get($account, 'messages', array_filter([
                'q' => $query,
                'maxResults' => 100,
                'pageToken' => $pageToken,
            ]))->json();

            foreach ((array) ($json['messages'] ?? []) as $message) {
                if (isset($message['id'], $message['threadId'])) {
                    $found[] = ['id' => (string) $message['id'], 'threadId' => (string) $message['threadId']];
                }
            }

            $pageToken = $json['nextPageToken'] ?? null;

            if (! is_string($pageToken)) {
                break;
            }
        }

        return $found;
    }

    /**
     * The Subject header of one message (headers only, no body).
     *
     * @throws GmailNotConnected
     * @throws RequestException
     * @throws ConnectionException
     */
    public function subjectOf(GoogleAccount $account, string $messageId): ?string
    {
        $response = $this->get($account, 'messages/'.rawurlencode($messageId), [
            'format' => 'metadata',
            'metadataHeaders' => 'Subject',
        ], allowNotFound: true);

        foreach ((array) $response->json('payload.headers', []) as $header) {
            if (strcasecmp((string) ($header['name'] ?? ''), 'Subject') === 0) {
                return (string) ($header['value'] ?? '');
            }
        }

        return null;
    }

    /**
     * The id of this mailbox's own thread holding the email with the given
     * RFC Message-ID (a recipient's thread id differs from the sender's).
     *
     * @return array{id: string, threadId: string}|null
     *
     * @throws GmailNotConnected
     * @throws RequestException
     * @throws ConnectionException
     */
    public function findMessageByRfcId(GoogleAccount $account, string $rfcMessageId): ?array
    {
        $matches = $this->search($account, 'rfc822msgid:'.trim($rfcMessageId, '<>'), 1);

        return $matches[0] ?? null;
    }

    /**
     * Only the thread's history id, to tell cheaply whether it changed.
     *
     * @throws GmailNotConnected
     * @throws RequestException
     * @throws ConnectionException
     */
    public function threadHistoryId(GoogleAccount $account, string $threadId): ?string
    {
        $response = $this->get($account, 'threads/'.rawurlencode($threadId), ['format' => 'minimal'], allowNotFound: true);

        return $response->successful() && is_string($response->json('historyId')) ? $response->json('historyId') : null;
    }

    /**
     * A whole thread with every message in full. Null when it no longer
     * exists in the mailbox.
     *
     * @return array<string, mixed>|null
     *
     * @throws GmailNotConnected
     * @throws RequestException
     * @throws ConnectionException
     */
    public function thread(GoogleAccount $account, string $threadId): ?array
    {
        $response = $this->get($account, 'threads/'.rawurlencode($threadId), ['format' => 'full'], allowNotFound: true);

        return $response->successful() ? $response->json() : null;
    }

    /**
     * One message in full, or null when it no longer exists.
     *
     * @return array<string, mixed>|null
     *
     * @throws GmailNotConnected
     * @throws RequestException
     * @throws ConnectionException
     */
    public function message(GoogleAccount $account, string $messageId): ?array
    {
        $response = $this->get($account, 'messages/'.rawurlencode($messageId), ['format' => 'full'], allowNotFound: true);

        return $response->successful() ? $response->json() : null;
    }

    /**
     * The bytes of one attachment, or null when it cannot be found.
     *
     * @throws GmailNotConnected
     * @throws RequestException
     * @throws ConnectionException
     */
    public function attachmentBytes(GoogleAccount $account, string $messageId, string $attachmentId): ?string
    {
        $response = $this->get($account, 'messages/'.rawurlencode($messageId).'/attachments/'.rawurlencode($attachmentId), allowNotFound: true);
        $data = $response->json('data');

        return $response->successful() && is_string($data) ? GmailMessageParser::decodeBase64Url($data) : null;
    }

    /**
     * @param  array<string, mixed>  $query
     *
     * @throws GmailNotConnected when Google refuses the refresh token or the read scope is missing
     * @throws RequestException
     * @throws ConnectionException
     */
    private function get(GoogleAccount $account, string $path, array $query = [], bool $allowNotFound = false): Response
    {
        $response = $this->request($account, $path, $query, false);

        if ($response->status() === 401) {
            $response = $this->request($account, $path, $query, true);
        }

        if ($response->status() === 403 && str_contains((string) $response->body(), 'insufficient')) {
            throw GmailNotConnected::missingReadScope();
        }

        if ($allowNotFound && $response->status() === 404) {
            return $response;
        }

        return GmailRequestException::throwIfFailed($response);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function request(GoogleAccount $account, string $path, array $query, bool $forceRefresh): Response
    {
        return app(GmailCircuitBreaker::class)->guard($account, fn () => Http::withToken($this->tokens->for($account, $forceRefresh))
            ->acceptJson()
            ->get(self::BASE_URL.$path, $query));
    }
}
