<?php

namespace App\Support\Gmail;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\GoogleAccount;
use App\Models\User;
use App\Notifications\UnusualMailboxSending;
use App\Support\Mailbox\MailboxAudit;
use App\Support\Monitoring\Alerts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * The portal's Gmail client for the in-portal mailbox. It only ever acts
 * on the signed-in user's own Gmail with their own token, refuses anyone
 * who may not use the mailbox, retries rate-limited reads with backoff
 * and jitter, and enforces the per-user sending limits. Nothing it reads
 * is stored, cached or logged by this class.
 */
class MailboxClient
{
    public const BASE_URL = 'https://gmail.googleapis.com/gmail/v1/users/me/';

    /**
     * @var array<int, GoogleAccount> accounts already looked up in this request
     */
    private array $accounts = [];

    public function __construct(private GmailAccessToken $tokens, private GmailSender $sender) {}

    /**
     * A GET on the user's own mailbox.
     *
     * @param  array<string, mixed>  $query
     *
     * @throws AuthorizationException when the user may not use the mailbox
     * @throws GmailNotConnected when the mailbox must be (re)connected
     * @throws RequestException when Gmail rejects the request
     * @throws ConnectionException when Google cannot be reached
     */
    public function get(User $user, string $path, array $query = []): Response
    {
        $account = $this->accountFor($user);
        $this->assertAllowedPath($path);

        $response = $this->withBackoff(fn (bool $forceRefresh) => app(GmailCircuitBreaker::class)->guard($account, fn () => Http::withToken($this->tokens->for($account, $forceRefresh))
            ->acceptJson()
            ->timeout($this->timeout())
            ->get(self::BASE_URL.$path, $query)));

        return GmailRequestException::throwIfFailed($response);
    }

    /**
     * Several GETs at once with one account lookup and one token, each
     * with the request timeout. A call that fails or times out comes back
     * as its exception instead of a response, so the caller can keep what
     * did load.
     *
     * @param  array<string, array{path: string, query?: array<string, mixed>}>  $requests
     * @return array<string, Response|ConnectionException|Throwable>
     *
     * @throws AuthorizationException when the user may not use the mailbox
     * @throws GmailNotConnected when the mailbox must be (re)connected
     */
    public function getMany(User $user, array $requests): array
    {
        $account = $this->accountFor($user);

        foreach ($requests as $request) {
            $this->assertAllowedPath($request['path']);
        }

        if ($requests === []) {
            return [];
        }

        $token = $this->tokens->for($account);
        $timeout = $this->timeout();

        return Http::pool(function (Pool $pool) use ($requests, $token, $timeout): array {
            $calls = [];

            foreach ($requests as $key => $request) {
                $calls[] = $pool->as($key)->withToken($token)->acceptJson()->timeout($timeout)
                    ->get(self::BASE_URL.$request['path'], $request['query'] ?? []);
            }

            return $calls;
        });
    }

    /**
     * A POST with a JSON body on the user's own mailbox (label changes,
     * new drafts).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException when the user may not use the mailbox
     * @throws GmailNotConnected when the mailbox must be (re)connected
     * @throws RequestException when Gmail rejects the request
     * @throws ConnectionException when Google cannot be reached
     */
    public function post(User $user, string $path, array $data = []): Response
    {
        return $this->write($user, 'post', $path, $data);
    }

    /**
     * A PUT with a JSON body on the user's own mailbox (draft updates).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException when the user may not use the mailbox
     * @throws GmailNotConnected when the mailbox must be (re)connected
     * @throws RequestException when Gmail rejects the request
     * @throws ConnectionException when Google cannot be reached
     */
    public function put(User $user, string $path, array $data = []): Response
    {
        return $this->write($user, 'put', $path, $data);
    }

    /**
     * A DELETE on the user's own mailbox (a draft that was sent).
     *
     * @throws AuthorizationException when the user may not use the mailbox
     * @throws GmailNotConnected when the mailbox must be (re)connected
     * @throws RequestException when Gmail rejects the request
     * @throws ConnectionException when Google cannot be reached
     */
    public function delete(User $user, string $path): Response
    {
        return $this->write($user, 'delete', $path, []);
    }

    /**
     * @param  'post'|'put'|'delete'  $method
     * @param  array<string, mixed>  $data
     */
    private function write(User $user, string $method, string $path, array $data): Response
    {
        $account = $this->accountFor($user);
        $this->assertAllowedPath($path);

        $response = $this->withBackoff(fn (bool $forceRefresh) => app(GmailCircuitBreaker::class)->guard($account, fn () => Http::withToken($this->tokens->for($account, $forceRefresh))
            ->acceptJson()
            ->timeout($this->timeout())
            ->{$method}(self::BASE_URL.$path, $data)));

        return GmailRequestException::throwIfFailed($response);
    }

    /**
     * Send an email from the user's own Gmail, within the limits.
     *
     * @throws AuthorizationException when the user may not use the mailbox
     * @throws MailboxSendBlocked when a recipient cap or sending limit stops it
     * @throws MailboxSendNeedsConfirmation when many recipients and not confirmed
     * @throws GmailNotConnected when the mailbox must be (re)connected
     * @throws RequestException when Gmail rejects the message
     * @throws ConnectionException when Google cannot be reached
     */
    public function send(User $user, Email $email, bool $confirmed = false, ?string $threadId = null): GmailSentMessage
    {
        $this->accountFor($user);
        $this->assertMaySend($user, $email, $confirmed);

        $recipients = $this->recipientCount($email);
        $this->reserveRecipients($user, $recipients);

        try {
            $this->reserveSlot($user);
        } catch (Throwable $exception) {
            $this->releaseRecipients($user, $recipients);

            throw $exception;
        }

        try {
            $sent = $this->sender->send($user, $email, $threadId);
        } catch (Throwable $exception) {
            $this->releaseSlot($user);
            $this->releaseRecipients($user, $recipients);

            throw $exception;
        }

        $this->alertIfHeavy($user);

        return $sent;
    }

    /**
     * Checks the recipient rules and sending limits, then saves the email
     * as a Gmail draft (nothing is sent) and returns the draft id. The
     * portal later sends that draft by its id alone.
     *
     * @throws AuthorizationException when the user may not use the mailbox
     * @throws MailboxSendBlocked when a recipient cap or sending limit stops it
     * @throws MailboxSendNeedsConfirmation when many recipients and not confirmed
     * @throws GmailNotConnected when the mailbox must be (re)connected
     * @throws RequestException when Gmail rejects the message
     * @throws ConnectionException when Google cannot be reached
     */
    public function createDraftToSend(User $user, Email $email, bool $confirmed = false, ?string $threadId = null): string
    {
        $this->accountFor($user);
        $this->assertMaySend($user, $email, $confirmed);

        $recipients = $this->recipientCount($email);
        $this->reservePending($user);

        try {
            $this->reserveRecipients($user, $recipients);
        } catch (Throwable $exception) {
            $this->releasePending($user);

            throw $exception;
        }

        try {
            $draftId = $this->sender->createDraft($user, $email, $threadId);
        } catch (Throwable $exception) {
            $this->releasePending($user);
            $this->releaseRecipients($user, $recipients);

            throw $exception;
        }

        Cache::put('mailbox-draft-recipients:'.$draftId, $recipients, 86400);

        return $draftId;
    }

    /**
     * Closes the books on a queued draft: it was sent (its recipients stay
     * counted) or it was undone, failed or vanished (its recipients and its
     * pending place are given back). Safe to call more than once.
     */
    public function settleDraft(User $user, string $draftId, bool $sent): void
    {
        $recipients = Cache::pull('mailbox-draft-recipients:'.$draftId);

        if ($recipients === null) {
            return;
        }

        $this->releasePending($user);

        if (! $sent) {
            $this->releaseRecipients($user, (int) $recipients);
        }
    }

    /**
     * Sends a Gmail draft by id. False when the draft no longer exists
     * (it was undone or already sent), in which case nothing is counted.
     *
     * @throws AuthorizationException when the user may not use the mailbox
     * @throws MailboxSendBlocked when a sending limit stops it
     * @throws GmailNotConnected when the mailbox must be (re)connected
     * @throws RequestException when Gmail rejects the request
     * @throws ConnectionException when Google cannot be reached
     */
    public function sendDraft(User $user, string $draftId): bool
    {
        $this->accountFor($user);
        $this->reserveSlot($user);

        try {
            $this->post($user, 'drafts/send', ['id' => $draftId]);
        } catch (Throwable $exception) {
            $this->releaseSlot($user);

            if ($exception instanceof RequestException && $exception->response->status() === 404) {
                $this->settleDraft($user, $draftId, false);

                return false;
            }

            throw $exception;
        }

        $this->settleDraft($user, $draftId, true);
        $this->alertIfHeavy($user);

        return true;
    }

    /**
     * @throws MailboxSendBlocked
     * @throws MailboxSendNeedsConfirmation
     */
    private function assertMaySend(User $user, Email $email, bool $confirmed): void
    {
        $recipients = $this->recipientCount($email);

        if ($recipients < 1) {
            throw new MailboxSendBlocked(__('Add at least one recipient.'));
        }

        if ($recipients > (int) config('mailbox.send.max_recipients')) {
            throw new MailboxSendBlocked(__('An email can go to at most :max recipients.', ['max' => config('mailbox.send.max_recipients')]));
        }

        if ($recipients > (int) config('mailbox.send.confirm_above') && ! $confirmed) {
            throw new MailboxSendNeedsConfirmation($recipients);
        }

        $this->assertWithinLimits($user);
    }

    /**
     * @throws MailboxSendBlocked
     */
    private function assertWithinLimits(User $user): void
    {
        $hourKey = 'mailbox-send-hour:'.$user->id;
        $dayKey = 'mailbox-send-day:'.$user->id;

        if (RateLimiter::tooManyAttempts($hourKey, (int) config('mailbox.send.per_hour'))
            || RateLimiter::tooManyAttempts($dayKey, (int) config('mailbox.send.per_day'))) {
            $this->alertSuperAdmins($user, RateLimiter::attempts($hourKey), limitReached: true);

            throw new MailboxSendBlocked(__('You have reached the sending limit. Try again later.'));
        }
    }

    /**
     * Counts the send before it happens. The counters are incremented
     * atomically, so concurrent sends cannot all slip under the limit.
     *
     * @throws MailboxSendBlocked
     */
    private function reserveSlot(User $user): void
    {
        $hourKey = 'mailbox-send-hour:'.$user->id;

        $hour = RateLimiter::hit($hourKey, 3600);
        $day = RateLimiter::hit('mailbox-send-day:'.$user->id, 86400);

        if ($hour > (int) config('mailbox.send.per_hour') || $day > (int) config('mailbox.send.per_day')) {
            $this->releaseSlot($user);
            $this->alertSuperAdmins($user, RateLimiter::attempts($hourKey), limitReached: true);
            MailboxAudit::record($user, 'send blocked', ['limit' => true]);

            throw new MailboxSendBlocked(__('You have reached the sending limit. Try again later.'));
        }
    }

    private function recipientCount(Email $email): int
    {
        return count($email->getTo()) + count($email->getCc()) + count($email->getBcc());
    }

    /**
     * @throws MailboxSendBlocked
     */
    private function reserveRecipients(User $user, int $count): void
    {
        $total = RateLimiter::increment('mailbox-recipients-day:'.$user->id, 86400, $count);

        if ($total > (int) config('mailbox.send.recipients_per_day')) {
            $this->releaseRecipients($user, $count);
            MailboxAudit::record($user, 'send blocked', ['recipient_limit' => true]);

            throw new MailboxSendBlocked(__('You have reached the daily limit of recipients. Try again tomorrow.'));
        }
    }

    private function releaseRecipients(User $user, int $count): void
    {
        $key = 'mailbox-recipients-day:'.$user->id;

        RateLimiter::decrement($key, 86400, $count);

        if (RateLimiter::attempts($key) < 0) {
            RateLimiter::resetAttempts($key);
        }
    }

    /**
     * @throws MailboxSendBlocked
     */
    private function reservePending(User $user): void
    {
        $pending = RateLimiter::increment('mailbox-pending:'.$user->id, 600);

        if ($pending > (int) config('mailbox.send.max_pending')) {
            $this->releasePending($user);

            throw new MailboxSendBlocked(__('Too many emails are waiting to go out. Wait a moment and try again.'));
        }
    }

    private function releasePending(User $user): void
    {
        $key = 'mailbox-pending:'.$user->id;

        RateLimiter::decrement($key, 600);

        if (RateLimiter::attempts($key) < 0) {
            RateLimiter::resetAttempts($key);
        }
    }

    private function releaseSlot(User $user): void
    {
        RateLimiter::decrement('mailbox-send-hour:'.$user->id, 3600);
        RateLimiter::decrement('mailbox-send-day:'.$user->id, 86400);
    }

    /**
     * Only the mailbox resources the portal uses may be requested.
     *
     * @throws AuthorizationException
     */
    private function assertAllowedPath(string $path): void
    {
        if (preg_match('#^(messages|threads|drafts|labels)(/[A-Za-z0-9_%][A-Za-z0-9_%.-]{0,1023}){0,3}$#D', $path) !== 1) {
            throw new AuthorizationException('That mailbox path is not allowed.');
        }
    }

    private function alertIfHeavy(User $user): void
    {
        $hourKey = 'mailbox-send-hour:'.$user->id;
        $lastHour = RateLimiter::attempts($hourKey);

        if ($lastHour >= (int) config('mailbox.send.alert_per_hour')) {
            $this->alertSuperAdmins($user, $lastHour, limitReached: false);
        }
    }

    /**
     * @throws AuthorizationException
     * @throws GmailNotConnected
     */
    private function accountFor(User $user): GoogleAccount
    {
        if (! $user->canUseMailbox()) {
            throw new AuthorizationException('The mailbox is not enabled for this account.');
        }

        $account = $this->accounts[$user->id] ??= $user->googleAccount()->first();

        if ($account === null) {
            throw GmailNotConnected::notConnected();
        }

        if ($account->needs_reconnect) {
            throw GmailNotConnected::reconnectRequired();
        }

        if (! $account->hasModifyScope()) {
            throw GmailNotConnected::missingMailboxScope();
        }

        return $account;
    }

    /**
     * Retries on 429 and rate-limit 403 answers with exponential backoff
     * and jitter, and once on 401 with a freshly refreshed token.
     *
     * @param  callable(bool): Response  $request
     */
    private function withBackoff(callable $request): Response
    {
        $attempts = max(1, (int) config('mailbox.retry.max_attempts'));
        $refreshed = false;
        $response = $request(false);

        for ($attempt = 1; $attempt < $attempts; $attempt++) {
            if ($response->status() === 401 && ! $refreshed) {
                $refreshed = true;
                $response = $request(true);

                continue;
            }

            if (! $this->isRateLimited($response)) {
                break;
            }

            Sleep::for($this->backoffMilliseconds($attempt))->milliseconds();
            $response = $request(false);
        }

        return $response;
    }

    private function timeout(): int
    {
        return max(1, (int) config('mailbox.http.timeout'));
    }

    private function isRateLimited(Response $response): bool
    {
        if ($response->status() === 429) {
            return true;
        }

        return $response->status() === 403 && str_contains((string) $response->body(), 'ateLimitExceeded');
    }

    /**
     * Exponential backoff with jitter, capped.
     */
    private function backoffMilliseconds(int $attempt): int
    {
        $ceiling = max(1, min((int) config('mailbox.retry.max_ms'), (int) config('mailbox.retry.base_ms') * (1 << ($attempt - 1))));

        return random_int(intdiv($ceiling, 2), $ceiling);
    }

    /**
     * Alerts every active Super Admin at most once an hour per user.
     */
    private function alertSuperAdmins(User $user, int $sentLastHour, bool $limitReached): void
    {
        Alerts::raise(
            AlertType::MailboxSendSpike,
            AlertSeverity::Critical,
            (string) $user->id,
            "{$user->name}'s mailbox sent {$sentLastHour} emails in the last hour".($limitReached ? ' and reached its limit.' : '.'),
            accumulate: false,
        );

        if (! Cache::add('mailbox-send-alert:'.$user->id, true, 3600)) {
            return;
        }

        Notification::send(
            User::query()->role(RoleName::SuperAdmin->value)->where('status', UserStatus::Active)->get(),
            new UnusualMailboxSending($user->id, $sentLastHour, $limitReached),
        );
    }
}
