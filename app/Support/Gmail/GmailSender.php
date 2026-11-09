<?php

namespace App\Support\Gmail;

use App\Models\GoogleAccount;
use App\Models\StudentMailSender;
use App\Models\User;
use App\Support\Mail\MailSafetyGuard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Sends a MIME email from a staff member's own connected Gmail through
 * the Gmail API, refreshing the access token when it has expired. If
 * Google refuses the refresh token, the account is marked as needing a
 * reconnect.
 */
class GmailSender
{
    public const SEND_URL = 'https://gmail.googleapis.com/upload/gmail/v1/users/me/messages/send?uploadType=multipart';

    public const DRAFT_URL = 'https://gmail.googleapis.com/upload/gmail/v1/users/me/drafts?uploadType=multipart';

    public const TOKEN_URL = GmailAccessToken::TOKEN_URL;

    public const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    /**
     * Pass the thread id Gmail returned for the sender's previous email
     * of the same conversation to keep it in one thread in their mailbox
     * (Gmail also needs the same subject for that).
     *
     * @throws GmailSendBlocked when the non-production mail guard forbids sending
     * @throws GmailNotConnected when the sender must (re)connect Gmail
     * @throws RequestException when Gmail rejects the message
     * @throws ConnectionException when Google cannot be reached
     */
    public function send(User $sender, Email $email, ?string $threadId = null): GmailSentMessage
    {
        $account = $this->prepare($sender, $email);

        return $this->deliver($account, $email, $threadId);
    }

    /**
     * Saves the finished email as a Gmail draft in the sender's own mailbox
     * (the same guard, From address and redirect as a direct send apply) and
     * returns the draft id. Nothing is sent.
     *
     * @throws GmailSendBlocked when the non-production mail guard forbids sending
     * @throws GmailNotConnected when the sender must (re)connect Gmail
     * @throws RequestException when Gmail rejects the message
     * @throws ConnectionException when Google cannot be reached
     */
    public function createDraft(User $sender, Email $email, ?string $threadId = null): string
    {
        $account = $this->prepare($sender, $email);

        $response = $this->guarded($account, fn () => $this->postDraft($this->accessToken($account), $email, $threadId));

        if ($response->status() === 401) {
            $response = $this->guarded($account, fn () => $this->postDraft($this->accessToken($account, forceRefresh: true), $email, $threadId));
        }

        GmailRequestException::throwIfFailed($response);

        return (string) $response->json('id');
    }

    /**
     * @throws GmailSendBlocked
     * @throws GmailNotConnected
     */
    private function prepare(User $sender, Email $email): GoogleAccount
    {
        $blockedReason = MailSafetyGuard::blockedReason();

        if ($blockedReason !== null) {
            throw new GmailSendBlocked($blockedReason);
        }

        $account = $sender->googleAccount;

        if ($account === null) {
            throw GmailNotConnected::notConnected();
        }

        if ($account->needs_reconnect) {
            throw GmailNotConnected::reconnectRequired();
        }

        $email->from(new Address($account->google_email, $sender->name));
        $this->applyAlwaysTo($email);

        return $account;
    }

    /**
     * Send a finished MIME email from a department's student-mail sender
     * account. The non-production mail guard and redirect are not applied
     * here: they already ran on the mail message before it reached the
     * transport.
     *
     * @throws GmailNotConnected when Google refuses the account's refresh token
     * @throws RequestException when Gmail rejects the message
     * @throws ConnectionException when Google cannot be reached
     */
    public function sendFromSenderAccount(StudentMailSender $account, Email $email): GmailSentMessage
    {
        $email->from(new Address($account->google_email, (string) config('mail.from.name')));

        return $this->deliver($account, $email, null);
    }

    private function deliver(GoogleAccount|StudentMailSender $account, Email $email, ?string $threadId): GmailSentMessage
    {
        $response = $this->guarded($account, fn () => $this->post($this->accessToken($account), $email, $threadId));

        if ($response->status() === 401) {
            $response = $this->guarded($account, fn () => $this->post($this->accessToken($account, forceRefresh: true), $email, $threadId));
        }

        GmailRequestException::throwIfFailed($response);

        $sentThreadId = $response->json('threadId');

        return new GmailSentMessage((string) $response->json('id'), is_string($sentThreadId) ? $sentThreadId : null);
    }

    /**
     * @param  callable(): Response  $call
     */
    private function guarded(GoogleAccount|StudentMailSender $account, callable $call): Response
    {
        return app(GmailCircuitBreaker::class)->guard($account, $call);
    }

    /**
     * Revoke the tokens at Google. A failure is ignored: the tokens are
     * deleted from the portal either way.
     */
    public function revoke(GoogleAccount|StudentMailSender $account): bool
    {
        return $this->revokeToken($account->refresh_token);
    }

    /**
     * Revoke one token at Google. True when Google accepted the
     * revocation; false on any failure (which is never thrown).
     */
    public function revokeToken(string $token): bool
    {
        return (bool) rescue(fn () => Http::asForm()->post(self::REVOKE_URL, [
            'token' => $token,
        ])->successful(), false, report: false);
    }

    /**
     * @throws GmailNotConnected when Google refuses the refresh token
     */
    private function accessToken(GoogleAccount|StudentMailSender $account, bool $forceRefresh = false): string
    {
        return app(GmailAccessToken::class)->for($account, $forceRefresh);
    }

    /**
     * A multipart upload: JSON metadata (the thread id) and the raw MIME
     * message, which may be larger than a JSON "raw" field allows.
     */
    private function post(string $accessToken, Email $email, ?string $threadId): Response
    {
        return $this->upload(self::SEND_URL, $accessToken, $email, $threadId === null ? [] : ['threadId' => $threadId]);
    }

    private function postDraft(string $accessToken, Email $email, ?string $threadId): Response
    {
        return $this->upload(self::DRAFT_URL, $accessToken, $email, $threadId === null ? [] : ['message' => ['threadId' => $threadId]]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function upload(string $url, string $accessToken, Email $email, array $metadata): Response
    {
        $boundary = 'portal-'.bin2hex(random_bytes(12));
        $body = "--{$boundary}\r\n"
            ."Content-Type: application/json; charset=UTF-8\r\n\r\n"
            .json_encode($metadata === [] ? (object) [] : $metadata)."\r\n"
            ."--{$boundary}\r\n"
            ."Content-Type: message/rfc822\r\n\r\n"
            .$email->toString()."\r\n"
            ."--{$boundary}--";

        return Http::withToken($accessToken)
            ->withBody($body, 'multipart/related; boundary='.$boundary)
            ->post($url);
    }

    /**
     * Outside production, MAIL_ALWAYS_TO (if set) catches Gmail emails
     * too, just like the SMTP mailer.
     */
    private function applyAlwaysTo(Email $email): void
    {
        $alwaysTo = config('mail.always_to');

        if (app()->isProduction() || ! is_string($alwaysTo) || $alwaysTo === '') {
            return;
        }

        $originalTo = $this->addressList($email->getTo());
        $originalCc = $this->addressList($email->getCc());

        $email->to($alwaysTo);
        $email->getHeaders()->remove('Cc');
        $email->getHeaders()->remove('Bcc');

        $note = 'Redirected by MAIL_ALWAYS_TO. Originally sent to: '.($originalTo ?: '-').'; copied to: '.($originalCc ?: '-');

        if ($email->getHtmlBody() !== null) {
            $email->html('<p style="padding:8px;background:#fff7e0;border:1px solid #e6d08a;">'.e($note).'</p>'.$email->getHtmlBody());
        }

        if ($email->getTextBody() !== null) {
            $email->text('['.$note."]\n\n".$email->getTextBody());
        }
    }

    /**
     * @param  array<int, Address>  $addresses
     */
    private function addressList(array $addresses): string
    {
        return implode(', ', array_map(fn (Address $address) => $address->getAddress(), $addresses));
    }
}
