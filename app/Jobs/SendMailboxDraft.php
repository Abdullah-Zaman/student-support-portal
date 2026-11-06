<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\MailboxSendFailed;
use App\Support\Gmail\MailboxClient;
use App\Support\Mailbox\MailboxAudit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends a mailbox user's Gmail draft once the Undo window has passed. The
 * payload holds only the user id and the Gmail draft id, never any part of
 * the email. Undo removes the draft, so a late run finds nothing to send.
 * It never retries (a second try after an unclear failure could send
 * twice), and a failed send leaves the draft in Gmail Drafts so nothing
 * the user wrote is lost.
 */
class SendMailboxDraft implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $userId, public string $draftId) {}

    public function failed(Throwable $exception): void
    {
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        app(MailboxClient::class)->settleDraft($user, $this->draftId, false);
        $user->notify(new MailboxSendFailed);
    }

    public function handle(MailboxClient $client): void
    {
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        try {
            $sent = $client->sendDraft($user, $this->draftId);
        } catch (Throwable $exception) {
            MailboxAudit::record($user, 'send failed', ['draft_id' => $this->draftId]);

            throw $exception;
        }

        if ($sent) {
            MailboxAudit::record($user, 'sent email', ['draft_id' => $this->draftId]);
        }
    }
}
