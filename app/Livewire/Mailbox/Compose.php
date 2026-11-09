<?php

namespace App\Livewire\Mailbox;

use App\Jobs\SendMailboxDraft;
use App\Livewire\Attributes\IgnoreRepeatedSubmit;
use App\Livewire\Concerns\HasSubmitToken;
use App\Models\User;
use App\Support\Gmail\GmailMessageParser;
use App\Support\Gmail\GmailNotConnected;
use App\Support\Gmail\GmailSendBlocked;
use App\Support\Gmail\GmailTemporarilyUnavailable;
use App\Support\Gmail\MailboxClient;
use App\Support\Gmail\MailboxSendBlocked;
use App\Support\Gmail\MailboxSendNeedsConfirmation;
use App\Support\Mailbox\ActionThrottle;
use App\Support\Mailbox\AttachmentGuard;
use App\Support\Mailbox\InvalidOutgoingMail;
use App\Support\Mailbox\MailboxAudit;
use App\Support\Mailbox\MessageAttachments;
use App\Support\Mailbox\MessageBodyExtractor;
use App\Support\Mailbox\OriginalMessage;
use App\Support\Mailbox\OutgoingAddresses;
use App\Support\Mailbox\OutgoingMailBuilder;
use App\Support\Mailbox\ThreadPresenter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Writes a new email, a reply, a reply all or a forward from the user's
 * own Gmail. Only what the user types sits in the component; the quoted
 * original and any forwarded attachments are fetched from Gmail at send
 * time. The draft autosaves to Gmail Drafts only, and Send waits a few
 * seconds with an Undo button (the countdown runs in the browser, so
 * nothing is queued anywhere). Every action re-checks the mailbox gate.
 */
#[Title('Write an email')]
class Compose extends Component
{
    use HasSubmitToken, WithFileUploads;

    #[Locked]
    public string $mode = OutgoingMailBuilder::MODE_NEW;

    #[Locked]
    public string $messageId = '';

    #[Locked]
    public string $threadId = '';

    #[Locked]
    public string $draftId = '';

    #[Locked]
    public int $originalAttachmentCount = 0;

    #[Locked]
    public string $pendingDraftId = '';

    public string $to = '';

    public string $cc = '';

    public string $bcc = '';

    public string $subject = '';

    public string $body = '';

    public bool $showCopies = false;

    public bool $includeOriginalAttachments = true;

    public bool $confirmed = false;

    /**
     * A confirmation only covers the recipients it was given for.
     */
    public function updatedTo(): void
    {
        $this->confirmed = false;
    }

    public function updatedCc(): void
    {
        $this->confirmed = false;
    }

    public function updatedBcc(): void
    {
        $this->confirmed = false;
    }

    public int $confirmRecipients = 0;

    public string $undoneNotice = '';

    public string $sendError = '';

    public string $draftNotice = '';

    /**
     * @var array<int, TemporaryUploadedFile>
     */
    public array $files = [];

    public function mount(OutgoingMailBuilder $builder): void
    {
        $this->guard();

        $draftId = (string) request()->query('draft', '');

        if ($draftId !== '') {
            $this->openDraft($draftId);

            return;
        }

        $mode = (string) request()->query('mode', OutgoingMailBuilder::MODE_NEW);
        $this->mode = in_array($mode, OutgoingMailBuilder::MODES, true) ? $mode : OutgoingMailBuilder::MODE_NEW;

        if ($this->mode === OutgoingMailBuilder::MODE_NEW) {
            return;
        }

        $messageId = (string) request()->query('message', '');

        if (preg_match('/^[A-Za-z0-9]{1,64}$/D', $messageId) !== 1) {
            $this->mode = OutgoingMailBuilder::MODE_NEW;

            return;
        }

        $this->messageId = $messageId;

        try {
            $original = $this->loadOriginal();
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->sendError = $this->messageFor($exception);

            return;
        }

        if ($original === null) {
            $this->sendError = __('The email you are answering is not available any more.');

            return;
        }

        $this->threadId = $original->threadId;
        $this->subject = $builder->prefixedSubject($original->subject, $this->mode);

        if ($this->mode === OutgoingMailBuilder::MODE_FORWARD) {
            $this->originalAttachmentCount = count($original->attachments);

            return;
        }

        $recipients = $builder->replyRecipients($original, $this->mode, (string) $this->ownAddress());
        $this->to = implode(', ', $recipients['to']);
        $this->cc = implode(', ', $recipients['cc']);
        $this->showCopies = $this->cc !== '';
    }

    /**
     * Fills the form from one of the user's own Gmail drafts so it can be
     * finished and sent. Saving updates that same draft; sending removes
     * it. Attachments of the draft are not carried into the form.
     */
    private function openDraft(string $draftId): void
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $draftId) !== 1) {
            $this->sendError = __('This draft is not available any more.');

            return;
        }

        try {
            $message = (array) $this->gmail('drafts/'.$draftId, ['format' => 'full'])->json('message', []);
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->sendError = $exception instanceof RequestException && $exception->response->status() === 404
                ? __('This draft is not available any more.')
                : $this->messageFor($exception);

            return;
        }

        $payload = (array) ($message['payload'] ?? []);
        $headers = app(ThreadPresenter::class)->headers($payload);
        $extractor = app(MessageBodyExtractor::class);
        $text = $extractor->plainTextOnly($payload) ?? trim(html_entity_decode(strip_tags((string) preg_replace('#<(br|/p|/div)[^>]*>#i', "\n", $extractor->html($payload)))));

        $this->draftId = $draftId;
        $this->threadId = preg_match('/^[A-Za-z0-9]{1,64}$/D', (string) ($message['threadId'] ?? '')) === 1 ? (string) $message['threadId'] : '';
        $this->to = (string) ($headers['to'] ?? '');
        $this->cc = (string) ($headers['cc'] ?? '');
        $this->bcc = (string) ($headers['bcc'] ?? '');
        $this->subject = (string) ($headers['subject'] ?? '');
        $this->body = $text;
        $this->showCopies = $this->cc !== '' || $this->bcc !== '';

        if (MessageAttachments::of($payload) !== []) {
            $this->draftNotice = __('This draft had attachments. Add them again before sending.');
        }
    }

    /**
     * Saves the finished email as a Gmail draft and queues a delayed job
     * that sends that draft by id (nothing but ids goes into the queue), so
     * Undo can still stop it and closing the tab does not. Returns whether
     * the countdown may start.
     */
    #[IgnoreRepeatedSubmit]
    public function send(OutgoingMailBuilder $builder): bool
    {
        $this->guard();
        $this->sendError = '';
        $this->confirmRecipients = 0;

        if ($this->pendingDraftId !== '') {
            return false;
        }

        [$to, $cc, $bcc] = $this->recipients();
        $this->validateFields();

        $user = $this->user();

        try {
            $original = null;

            if ($this->mode !== OutgoingMailBuilder::MODE_NEW) {
                $original = $this->loadOriginal();

                if ($original === null) {
                    $this->sendError = __('The email you are answering is not available any more.');

                    return false;
                }
            }

            $attachments = [...$this->uploadedAttachments(), ...$this->forwardedAttachments($original)];

            $email = $builder->build(
                fromAddress: $this->ownAddress(),
                fromName: $user->name,
                to: $to,
                cc: $cc,
                bcc: $bcc,
                subject: $this->subject,
                body: $this->body,
                mode: $this->mode,
                original: $original,
                attachments: $attachments,
            );

            $draftId = app(MailboxClient::class)->createDraftToSend($user, $email, $this->confirmed, $this->threadId !== '' ? $this->threadId : null);
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (MailboxSendNeedsConfirmation $exception) {
            $this->confirmRecipients = $exception->recipientCount;

            return false;
        } catch (Throwable $exception) {
            $this->sendError = $this->messageFor($exception);

            return false;
        }

        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $draftId) !== 1) {
            $this->sendError = __('The email could not be sent. Try again.');

            return false;
        }

        $this->pendingDraftId = $draftId;
        MailboxAudit::record($user, 'queued email', ['draft_id' => $draftId, 'recipients' => count($to) + count($cc) + count($bcc)]);
        SendMailboxDraft::dispatch($user->id, $draftId)->delay(now()->addSeconds((int) config('mailbox.compose.undo_seconds')));
        $this->removeDraft();

        return true;
    }

    /**
     * Stops the queued send by removing its Gmail draft: the job then finds
     * nothing to send. If the draft is already gone the email has gone out.
     */
    public function undo(): void
    {
        $this->guard();

        if ($this->pendingDraftId === '') {
            return;
        }

        try {
            app(MailboxClient::class)->delete($this->user(), 'drafts/'.$this->pendingDraftId);
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (RequestException $exception) {
            if ($exception->response->status() === 404) {
                $this->finish();

                return;
            }

            $this->sendError = __('Gmail could not be reached. The email may still be sent.');

            return;
        } catch (Throwable) {
            $this->sendError = __('Gmail could not be reached. The email may still be sent.');

            return;
        }

        app(MailboxClient::class)->settleDraft($this->user(), $this->pendingDraftId, false);
        MailboxAudit::record($this->user(), 'undid send', ['draft_id' => $this->pendingDraftId]);
        $this->pendingDraftId = '';
        $this->confirmed = false;
        $this->undoneNotice = __('Sending undone. Your email was not sent.');
    }

    /**
     * Ends the countdown: cleans up the temporary uploads and goes to Sent.
     */
    public function finish(): void
    {
        $this->guard();

        foreach ($this->files as $file) {
            $file->delete();
        }

        $this->pendingDraftId = '';
        session()->flash('mailbox-status', __('Email sent'));
        session()->flash('mailbox-status-url', route('mailbox.index', ['folder' => 'sent']));
        $this->redirectRoute('mailbox.index', ['folder' => 'sent'], navigate: true);
    }

    /**
     * Saves what is typed so far to Gmail Drafts (nothing else). Half-typed
     * recipients are skipped; failures only change the small status line.
     */
    public function saveDraft(OutgoingMailBuilder $builder): void
    {
        $this->guard();

        $to = OutgoingAddresses::parseLeniently($this->to);
        $cc = OutgoingAddresses::parseLeniently($this->cc);
        $bcc = OutgoingAddresses::parseLeniently($this->bcc);
        $subject = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', mb_substr($this->subject, 0, (int) config('mailbox.compose.max_subject'))));
        $body = str_replace("\0", '', mb_substr($this->body, 0, (int) config('mailbox.compose.max_body')));

        if ($to === [] && $cc === [] && $bcc === [] && $subject === '' && trim($body) === '') {
            return;
        }

        $user = $this->user();

        try {
            $email = $builder->build(
                fromAddress: $this->ownAddress(),
                fromName: $user->name,
                to: $to,
                cc: $cc,
                bcc: $bcc,
                subject: $subject,
                body: $body,
            );

            $message = ['raw' => rtrim(strtr(base64_encode($email->toString()), '+/', '-_'), '=')];

            if ($this->threadId !== '') {
                $message['threadId'] = $this->threadId;
            }

            $client = app(MailboxClient::class);

            if ($this->draftId !== '') {
                $client->put($user, 'drafts/'.$this->draftId, ['message' => $message]);
            } else {
                $id = (string) $client->post($user, 'drafts', ['message' => $message])->json('id');

                if (preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $id) === 1) {
                    $this->draftId = $id;
                }
            }

            $this->draftNotice = __('Draft saved');
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable) {
            $this->draftNotice = __('Draft not saved');
        }
    }

    public function discard(): void
    {
        $this->guard();
        $this->removeDraft();

        foreach ($this->files as $file) {
            $file->delete();
        }

        $this->redirectRoute('mailbox.index', navigate: true);
    }

    public function removeFile(int $index): void
    {
        $this->guard();

        if (isset($this->files[$index])) {
            $this->files[$index]->delete();
            unset($this->files[$index]);
            $this->files = array_values($this->files);
        }
    }

    public function render(): View
    {
        $this->guard();

        return view('livewire.mailbox.compose');
    }

    private function guard(): void
    {
        Gate::authorize('use-mailbox');
        ActionThrottle::hit($this->user());
    }

    /**
     * @throws GmailNotConnected
     */
    private function ownAddress(): string
    {
        $address = $this->user()->googleAccount()->value('google_email');

        return is_string($address) ? $address : throw GmailNotConnected::notConnected();
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    /**
     * @return array{0: list<string>, 1: list<string>, 2: list<string>}
     *
     * @throws ValidationException
     */
    private function recipients(): array
    {
        $parsed = [];

        foreach (['to', 'cc', 'bcc'] as $field) {
            try {
                $parsed[] = OutgoingAddresses::parse($this->{$field});
            } catch (InvalidOutgoingMail $exception) {
                throw ValidationException::withMessages([$field => $exception->getMessage()]);
            }
        }

        if ($parsed[0] === []) {
            throw ValidationException::withMessages(['to' => __('Add at least one recipient.')]);
        }

        return [$parsed[0], $parsed[1], $parsed[2]];
    }

    private function validateFields(): void
    {
        $this->validate([
            'subject' => ['required', 'string', 'max:'.config('mailbox.compose.max_subject'), 'not_regex:/[\x00-\x1F\x7F]/'],
            'body' => ['required', 'string', 'max:'.config('mailbox.compose.max_body'), 'not_regex:/\x00/'],
            'files' => ['array', 'max:'.config('mailbox.compose.max_files')],
            'files.*' => ['file', 'max:'.config('mailbox.compose.max_file_kb')],
        ]);

        $total = array_sum(array_map(fn (TemporaryUploadedFile $file): int => (int) $file->getSize(), $this->files));

        if ($total > (int) config('mailbox.compose.max_total_kb') * 1024) {
            throw ValidationException::withMessages(['files' => __('The attachments are too big together.')]);
        }

        $guard = app(AttachmentGuard::class);

        foreach ($this->files as $file) {
            $problem = $guard->problem($file->getClientOriginalName(), (string) $file->get());

            if ($problem !== null) {
                throw ValidationException::withMessages(['files' => $file->getClientOriginalName().': '.$problem]);
            }
        }
    }

    /**
     * @return list<array{name: string, mime: string, bytes: string}>
     */
    private function uploadedAttachments(): array
    {
        return array_values(array_map(fn (TemporaryUploadedFile $file): array => [
            'name' => $file->getClientOriginalName(),
            'mime' => (string) ($file->getMimeType() ?: 'application/octet-stream'),
            'bytes' => (string) $file->get(),
        ], $this->files));
    }

    /**
     * @return list<array{name: string, mime: string, bytes: string}>
     */
    private function forwardedAttachments(?OriginalMessage $original): array
    {
        if ($original === null || $this->mode !== OutgoingMailBuilder::MODE_FORWARD || ! $this->includeOriginalAttachments) {
            return [];
        }

        $budget = (int) config('mailbox.compose.max_total_kb') * 1024;
        $found = [];

        foreach ($original->attachments as $attachment) {
            $budget -= $attachment['size'];

            if ($budget < 0) {
                throw new InvalidOutgoingMail(__('The attachments are too big together.'));
            }

            $data = $this->gmail('messages/'.$original->id.'/attachments/'.rawurlencode($attachment['attachmentId']))->json('data');

            if (is_string($data)) {
                $bytes = GmailMessageParser::decodeBase64Url($data);
                $problem = app(AttachmentGuard::class)->problem($attachment['name'], $bytes);

                if ($problem !== null) {
                    throw new InvalidOutgoingMail($attachment['name'].': '.$problem);
                }

                $found[] = ['name' => $attachment['name'], 'mime' => $attachment['mime'], 'bytes' => $bytes];
            }
        }

        return $found;
    }

    private function loadOriginal(): ?OriginalMessage
    {
        return OriginalMessage::fromGmail((array) $this->gmail('messages/'.$this->messageId, ['format' => 'full'])->json());
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function gmail(string $path, array $query = []): Response
    {
        return app(MailboxClient::class)->get($this->user(), $path, $query);
    }

    private function removeDraft(): void
    {
        if ($this->draftId === '') {
            return;
        }

        try {
            app(MailboxClient::class)->delete($this->user(), 'drafts/'.$this->draftId);
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable) {
            // The draft stays in Gmail Drafts; it can be removed there.
        }

        $this->draftId = '';
    }

    private function messageFor(Throwable $exception): string
    {
        return match (true) {
            $exception instanceof MailboxSendBlocked,
            $exception instanceof GmailSendBlocked,
            $exception instanceof InvalidOutgoingMail,
            $exception instanceof GmailNotConnected => $exception->getMessage(),
            $exception instanceof RequestException && $exception->response->status() === 429 => __('Gmail is busy. Wait a minute, then try again.'),
            $exception instanceof RequestException && $exception->response->status() === 404 => __('The email you are answering is not available any more.'),
            $exception instanceof GmailTemporarilyUnavailable => __('Gmail is temporarily unavailable, try again shortly'),
            $exception instanceof ConnectionException, $exception instanceof RequestException => __('Gmail could not be reached. Your text is still here; try again in a moment.'),
            default => __('The email could not be sent. Try again.'),
        };
    }
}
