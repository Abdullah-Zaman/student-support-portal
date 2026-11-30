<?php

namespace App\Livewire\Correspondence;

use App\Actions\Correspondence\LogExternalReply;
use App\Actions\Correspondence\QueueCorrespondenceEmail;
use App\Actions\Correspondence\ReplyToCorrespondence;
use App\Actions\Correspondence\ReplyToMessage;
use App\Actions\Forwarding\ForwardApplication;
use App\Actions\Google\SyncGmailReplies;
use App\Concerns\ApplicationValidationRules;
use App\Concerns\ProvidesRecipientChoices;
use App\Enums\CorrespondenceEmailStatus;
use App\Enums\CorrespondenceParty;
use App\Enums\CorrespondenceType;
use App\Enums\ForwardTarget;
use App\Enums\RoleName;
use App\Livewire\Attributes\IgnoreRepeatedSubmit;
use App\Livewire\Concerns\HasSubmitToken;
use App\Models\Application;
use App\Models\CorrespondenceConversation;
use App\Models\CorrespondenceMessage;
use App\Models\OfficeContact;
use App\Models\User;
use App\Policies\CorrespondenceMessagePolicy;
use App\Support\Correspondence\AddressNames;
use App\Support\Correspondence\CorrespondenceEmailBuilder;
use App\Support\Correspondence\CorrespondenceInbox;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The "Conversations" panel of an application: the viewer's own private
 * staff conversations (list on the left, the selected chat on the right;
 * separate screens on mobile). Only conversations the viewer takes part
 * in are ever loaded, so another pair's messages cannot be reached even
 * by changing ids in a Livewire payload. Opening a conversation marks
 * messages to the viewer's role as seen. Embedded in the Admin Officer's
 * and the HOD/Dean's application views; never in a student's or the
 * Super Admin's.
 *
 * Each message has Reply (to its sender) and Reply all (sender, To and CC
 * except me), with the recipients pre-filled and editable; a message is
 * only ever loaded for someone who was its sender, To or CC.
 *
 * @property-read Collection<int, CorrespondenceConversation> $conversations
 * @property-read CorrespondenceConversation|null $selected
 * @property-read Collection<int, CorrespondenceMessage> $messages
 * @property-read array<int, array<mixed>|string> $forwardStatusLines
 * @property-read string|null $gmailNotice
 * @property-read string|null $inboxNotice
 * @property-read bool $canRefreshReplies
 * @property-read CorrespondenceMessage|null $replyingTo
 * @property-read array<string, string> $addressNames
 * @property-read array<int, array<int, string>> $recipientAddresses
 */
class Thread extends Component
{
    use ApplicationValidationRules, HasSubmitToken, ProvidesRecipientChoices, WithFileUploads;

    public const BODY_MAX_LENGTH = 2000;

    #[Locked]
    public Application $application;

    #[Locked]
    public ?string $selectedId = null;

    /**
     * On small screens: the chat instead of the conversation list.
     */
    public bool $showChat = false;

    public string $reply_body = '';

    /**
     * @var array<int, TemporaryUploadedFile>
     */
    public array $reply_attachments = [];

    /**
     * Idempotency key of the reply being written; a new one after each
     * send, so a double click posts it only once.
     */
    #[Locked]
    public string $reply_key = '';

    /**
     * The message being answered with Reply / Reply all, and the To and
     * Cc picks (see ForwardApplication::recipientsFromTokens() for the
     * form). Sent with reply_body / reply_attachments.
     */
    #[Locked]
    public ?int $replyingToId = null;

    #[Locked]
    public bool $replyToAll = false;

    /**
     * @var array<int, string>
     */
    public array $reply_to = [];

    /**
     * @var array<int, string>
     */
    public array $reply_cc = [];

    public string $external_body = '';

    /**
     * @var array<int, TemporaryUploadedFile>
     */
    public array $external_attachments = [];

    #[Locked]
    public string $external_key = '';

    public function mount(Application $application): void
    {
        $this->authorize('viewCorrespondence', $application);

        $this->application = $application;
        $this->reply_key = (string) Str::uuid();
        $this->external_key = (string) Str::uuid();

        $requested = (string) request()->query('conversation', '');
        $conversations = $this->conversations;

        $this->showChat = $requested !== '' && $conversations->contains('ulid', $requested);
        $this->selectedId = $this->showChat
            ? $requested
            : ($conversations->sortByDesc('unread_count')->first() ?? $conversations->first())?->ulid;

        $this->markSeen();
    }

    /**
     * The viewer's own conversations on this application, newest
     * activity first.
     *
     * @return Collection<int, CorrespondenceConversation>
     */
    #[Computed]
    public function conversations(): Collection
    {
        $user = Auth::user();
        $party = CorrespondenceParty::forRole($user->staffRole());

        $query = CorrespondenceConversation::query()
            ->visibleTo($user)
            ->where('application_id', $this->application->id)
            ->with(['latestMessage', 'application.student.user'])
            ->withCount(['messages as unread_count' => fn (Builder $query) => CorrespondenceInbox::constrainToUnread($query, $party, $user)]);

        $conversations = CorrespondenceInbox::withLatestReadableMessageId($query, $user)
            ->orderByDesc('latest_message_id')
            ->get();

        CorrespondenceConversation::withTitles($conversations, $user);

        return $conversations;
    }

    #[Computed]
    public function selected(): ?CorrespondenceConversation
    {
        return $this->conversations->firstWhere('ulid', $this->selectedId);
    }

    /**
     * @return Collection<int, CorrespondenceMessage>
     */
    #[Computed]
    public function messages(): Collection
    {
        if ($this->selected === null) {
            return new Collection;
        }

        return $this->selected->messages()
            ->readableBy(Auth::user())
            ->with(['sender', 'recipient', 'author', 'attachments', 'participants:id'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->each(fn (CorrespondenceMessage $message) => $message->setRelation('application', $this->application));
    }

    /**
     * What the viewer may do with each open message, by message id, from
     * one application check and the preloaded participants instead of
     * policy queries per message.
     *
     * @return array<int, array{reply: bool, replyAll: bool, retryEmail: bool}>
     */
    #[Computed]
    public function messageAbilities(): array
    {
        $user = Auth::user();
        $policy = app(CorrespondenceMessagePolicy::class);
        $canOpenApplication = $user->can('viewCorrespondence', $this->application);

        return $this->messages->mapWithKeys(fn (CorrespondenceMessage $message) => [
            $message->id => [
                'reply' => $policy->mayReplyWithin($user, $message, $canOpenApplication, all: false),
                'replyAll' => $policy->mayReplyWithin($user, $message, $canOpenApplication),
                'retryEmail' => $policy->retryEmail($user, $message),
            ],
        ])->all();
    }

    /**
     * A friendly name for every email address shown on the open messages
     * (To, CC and sender): the portal staff role, the Registrar, an office
     * contact or the application's student. Unknown addresses are absent so
     * the view shows them as they are. Keys are lower case.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function addressNames(): array
    {
        $addresses = $this->messages
            ->flatMap(fn (CorrespondenceMessage $message) => [$message->from_email, ...$this->toAddresses($message), ...($message->cc_emails ?? [])])
            ->filter(fn (?string $address) => $address !== null && trim($address) !== '')
            ->map(fn (string $address) => mb_strtolower(trim($address)))
            ->unique()
            ->values()
            ->all();

        return app(AddressNames::class)->for($this->application, $addresses);
    }

    /**
     * Every To address of each open message, by message id. A portal
     * message is stored as one row per To recipient (all sharing one
     * email), so the To line lists the whole group, like the email that
     * went out; an imported email keeps the To addresses it arrived with.
     *
     * @return array<int, array<int, string>>
     */
    #[Computed]
    public function recipientAddresses(): array
    {
        $groups = $this->messages->where('is_imported', false)->pluck('forward_group')->filter()->unique()->values();
        $groupRows = $groups->isEmpty()
            ? collect()
            : CorrespondenceMessage::query()
                ->where('application_id', $this->application->id)
                ->whereIn('forward_group', $groups)
                ->with('recipient')
                ->orderBy('id')
                ->get()
                ->groupBy('forward_group');
        $builder = app(CorrespondenceEmailBuilder::class);

        return $this->messages->mapWithKeys(fn (CorrespondenceMessage $message) => [
            $message->id => $message->is_imported
                ? $message->allToEmails()
                : array_values(array_filter($builder->recipientEmails(
                    $message->forward_group !== null ? ($groupRows[$message->forward_group] ?? collect([$message])) : collect([$message]),
                ))),
        ])->all();
    }

    /**
     * @return array<int, string>
     */
    public function toAddresses(CorrespondenceMessage $message): array
    {
        return $this->recipientAddresses[$message->id] ?? [];
    }

    /**
     * The sender shown in a message header: an imported email's sender is
     * looked up by address like the To and CC names; portal messages use
     * the sending user's name.
     */
    public function senderName(CorrespondenceMessage $message): string
    {
        if ($message->from_user_id === null && $message->from_email !== null && trim($message->from_email) !== '') {
            return $this->addressList([$message->from_email]);
        }

        return $message->senderName();
    }

    /**
     * Comma-separated names for a list of addresses, falling back to the
     * raw address when it is not known.
     *
     * @param  array<int, string>  $addresses
     */
    public function addressList(array $addresses): string
    {
        return collect($addresses)
            ->map(fn (string $address) => $this->addressNames[mb_strtolower(trim($address))] ?? $address)
            ->implode(', ');
    }

    /**
     * The message the open Reply / Reply all form answers, if the viewer
     * may still read it.
     */
    #[Computed]
    public function replyingTo(): ?CorrespondenceMessage
    {
        return $this->replyingToId === null ? null : $this->readableMessage($this->replyingToId);
    }

    /**
     * What the Admin Officer may know about forwards between the HOD,
     * Dean and Registrar, without any content: "HOD forwarded this to
     * the Dean on 27 Oct".
     *
     * @return array<int, array<mixed>|string>
     */
    #[Computed]
    public function forwardStatusLines(): array
    {
        if (Auth::user()->staffRole() !== RoleName::AdminOfficer) {
            return [];
        }

        return CorrespondenceMessage::query()
            ->where('application_id', $this->application->id)
            ->where('type', CorrespondenceType::Forward)
            ->where('from_party', '!=', CorrespondenceParty::AdminOfficer)
            ->where('to_party', '!=', CorrespondenceParty::AdminOfficer)
            ->orderBy('id')
            ->get(['id', 'from_party', 'to_party', 'forward_group', 'created_at'])
            ->groupBy(fn (CorrespondenceMessage $forward) => $forward->forward_group ?? 'single-'.$forward->id)
            ->map(function ($group) {
                $first = $group->first();

                return __(':from forwarded this to the :to on :date', [
                    'from' => $first->from_party->label(),
                    'to' => $group->map(fn (CorrespondenceMessage $forward) => __($forward->to_party->label()))->unique()->join(', '),
                    'date' => $first->created_at->format('j M'),
                ]);
            })
            ->values()
            ->all();
    }

    /**
     * Shown to anyone who can write here without a usable Gmail: their
     * messages are saved but wait until they connect it.
     */
    #[Computed]
    public function gmailNotice(): ?string
    {
        $user = Auth::user();
        $canWrite = $this->selected !== null
            && ($user->can('reply', $this->selected) || $user->can('logExternalReply', $this->selected));

        if (! $canWrite || $user->hasConnectedGmail()) {
            return null;
        }

        return $user->googleAccount?->needs_reconnect
            ? __('Reconnect your Gmail. Your messages are saved in the portal and will be emailed automatically once you reconnect.')
            : __('Connect your Gmail. Your messages are saved in the portal and will be emailed from your own Gmail automatically once you connect it.');
    }

    /**
     * Shown to a staff member whose Gmail cannot receive replies: it was
     * connected before replies existed (no read access) or Google
     * revoked it. Not shown when the writer's Gmail notice already says
     * to reconnect.
     */
    #[Computed]
    public function inboxNotice(): ?string
    {
        $account = Auth::user()->googleAccount;

        if ($account === null || $this->gmailNotice !== null || $account->canReceiveReplies()) {
            return null;
        }

        return __('Reconnect Gmail to receive replies.');
    }

    /**
     * Whether the viewer's Gmail can fetch replies right now.
     */
    #[Computed]
    public function canRefreshReplies(): bool
    {
        return Auth::user()->googleAccount?->canReceiveReplies() === true;
    }

    /**
     * "Refresh now": import replies for this application at once, instead
     * of waiting for the five-minute schedule. Rate limited per user.
     */
    public function refreshNow(SyncGmailReplies $sync): void
    {
        $this->authorize('viewCorrespondence', $this->application);

        $user = Auth::user();
        $account = $user->googleAccount()->first();

        if ($account === null || ! $account->canReceiveReplies()) {
            Flux::toast(variant: 'danger', text: __('Reconnect Gmail to receive replies.'));

            return;
        }

        $throttleKey = 'gmail-refresh-replies:'.$user->id;

        if (RateLimiter::tooManyAttempts($throttleKey, 4)) {
            Flux::toast(variant: 'danger', text: __('Too many refreshes. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($throttleKey)]));

            return;
        }

        RateLimiter::hit($throttleKey, 60);

        $result = $sync->handle($account, $this->application);
        $this->refreshThread();
        unset($this->canRefreshReplies, $this->inboxNotice);

        match ($result['status']) {
            'ok' => Flux::toast(variant: 'success', text: $result['imported'] > 0
                ? trans_choice(':count new reply imported.|:count new replies imported.', $result['imported'])
                : __('No new replies.')),
            'failed' => Flux::toast(variant: 'danger', text: __('Gmail could not be reached. Try again in a moment.')),
            default => Flux::toast(variant: 'danger', text: __('Reconnect Gmail to receive replies.')),
        };
    }

    public function selectConversation(string $conversationId): void
    {
        $conversation = $this->conversations->firstWhere('ulid', $conversationId);

        abort_if($conversation === null, 404);
        $this->authorize('view', $conversation);

        $this->selectedId = $conversation->ulid;
        $this->showChat = true;
        $this->cancelReply();
        $this->reset('reply_body', 'reply_attachments');
        $this->refreshThread();
    }

    public function backToList(): void
    {
        $this->showChat = false;
    }

    /**
     * Polled every 30 seconds, and called after a forward or remark is
     * posted elsewhere on the page.
     */
    #[On('correspondence-posted')]
    public function refreshThread(): void
    {
        $this->forgetComputed();

        if ($this->selectedId === null && $this->conversations->isNotEmpty()) {
            $this->selectedId = $this->conversations->first()->ulid;
            unset($this->selected);
        }

        $this->markSeen();
        $this->forgetComputed();
    }

    /**
     * Open the Reply (sender only) or Reply all form on a message, with
     * its recipients pre-filled.
     */
    public function startReply(int $messageId, bool $all, ReplyToMessage $replyToMessage): void
    {
        $message = $this->readableMessage($messageId);

        abort_if($message === null, 404);
        $this->authorize($all ? 'replyAll' : 'reply', $message);

        $recipients = $replyToMessage->defaultRecipients($message, Auth::user(), $all);

        $this->replyingToId = $message->id;
        $this->replyToAll = $all;
        $this->reply_to = $recipients['to'];
        $this->reply_cc = $recipients['cc'];
        $this->reset('reply_body', 'reply_attachments');
        $this->reply_key = (string) Str::uuid();
        unset($this->replyingTo);
    }

    public function cancelReply(): void
    {
        $this->reset('replyingToId', 'replyToAll', 'reply_to', 'reply_cc');
        unset($this->replyingTo);
    }

    #[IgnoreRepeatedSubmit]
    public function sendMessageReply(ReplyToMessage $replyToMessage): void
    {
        $message = $this->replyingToId !== null ? $this->readableMessage($this->replyingToId) : null;

        abort_if($message === null, 404);
        $this->authorize($this->replyToAll ? 'replyAll' : 'reply', $message);

        $this->reply_to = array_values(array_unique($this->reply_to));
        $this->reply_cc = array_values(array_diff(array_unique($this->reply_cc), $this->reply_to));

        $recipientRule = ['string', 'regex:/^(admin_officer|hod|dean|registrar|contact:\d+|email:[^\s@]+@[^\s@]+)$/i'];
        $validated = $this->validateWithFiles('reply_attachments', [
            'reply_body' => ['required', 'string', 'max:'.self::BODY_MAX_LENGTH],
            'reply_to' => ['required', 'array', 'min:1', 'max:'.ForwardApplication::MAX_RECIPIENTS],
            'reply_to.*' => $recipientRule,
            'reply_cc' => ['array', 'max:'.ForwardApplication::MAX_RECIPIENTS],
            'reply_cc.*' => $recipientRule,
        ], [
            'reply_body.required' => __('Write your message.'),
            'reply_to.required' => __('Choose at least one recipient.'),
            'reply_to.min' => __('Choose at least one recipient.'),
            'reply_to.max' => __('You can send to at most :max recipients at once.', ['max' => ForwardApplication::MAX_RECIPIENTS]),
            'reply_cc.max' => __('You can send to at most :max recipients at once.', ['max' => ForwardApplication::MAX_RECIPIENTS]),
            'reply_to.*.regex' => __('One of the recipients is not valid. Remove it and choose again.'),
            'reply_cc.*.regex' => __('One of the CC recipients is not valid. Remove it and choose again.'),
            'reply_to.*.string' => __('One of the recipients is not valid. Remove it and choose again.'),
            'reply_cc.*.string' => __('One of the CC recipients is not valid. Remove it and choose again.'),
        ]);

        try {
            $sent = $replyToMessage->handle(
                $message,
                Auth::user(),
                $validated['reply_to'],
                $validated['reply_cc'] ?? [],
                $validated['reply_body'],
                $this->reply_key,
                $this->reply_attachments,
            );
        } catch (ValidationException $exception) {
            $forwardErrors = $exception->validator->errors()->get('forward_recipients');

            if ($forwardErrors === []) {
                throw $exception;
            }

            throw ValidationException::withMessages(['reply_to' => $forwardErrors]);
        }

        $this->cancelReply();
        $this->reset('reply_body', 'reply_attachments');
        $this->reply_key = (string) Str::uuid();
        $this->refreshThread();

        Flux::toast(variant: 'success', text: $this->postedToast($sent->firstOrFail(), __('Message sent.')));
    }

    /**
     * Display names for recipient tokens, so a chip never shows a raw key
     * such as "contact:14" even when the contact is not in the pickable
     * offices list.
     *
     * @param  array<int, string>  $tokens
     * @return array<string, array{name: string, office: string|null}>
     */
    public function recipientLabels(array $tokens): array
    {
        $labels = [];
        $contactIds = [];

        foreach ($tokens as $token) {
            if (preg_match('/^contact:(\d+)$/', $token, $matches) === 1) {
                $contactIds[(int) $matches[1]] = $token;
            } elseif (str_starts_with($token, ForwardApplication::ADDRESS_TOKEN_PREFIX)) {
                $labels[$token] = ['name' => substr($token, strlen(ForwardApplication::ADDRESS_TOKEN_PREFIX)), 'office' => null];
            } elseif (($target = ForwardTarget::tryFrom($token)) !== null) {
                $labels[$token] = ['name' => __($target->label()), 'office' => null];
            }
        }

        foreach (OfficeContact::query()->with('office')->whereKey(array_keys($contactIds))->get() as $contact) {
            $labels['contact:'.$contact->id] = ['name' => $contact->name, 'office' => $contact->office?->name];
        }

        return $labels;
    }

    public function removeReplyAttachment(int $index): void
    {
        unset($this->reply_attachments[$index]);
        $this->reply_attachments = array_values($this->reply_attachments);
    }

    public function removeExternalAttachment(int $index): void
    {
        unset($this->external_attachments[$index]);
        $this->external_attachments = array_values($this->external_attachments);
    }

    #[IgnoreRepeatedSubmit]
    public function reply(ReplyToCorrespondence $replyToCorrespondence): void
    {
        $conversation = $this->selected;

        abort_if($conversation === null, 404);
        $this->authorize('reply', $conversation);

        $validated = $this->validateWithFiles('reply_attachments', [
            'reply_body' => ['required', 'string', 'max:'.self::BODY_MAX_LENGTH],
        ], [
            'reply_body.required' => __('Write your message.'),
        ]);

        $message = $replyToCorrespondence->handle(
            $conversation,
            Auth::user(),
            $validated['reply_body'],
            $this->reply_key,
            $this->reply_attachments,
        );

        $this->reset('reply_body', 'reply_attachments');
        $this->reply_key = (string) Str::uuid();
        $this->refreshThread();

        Flux::toast(variant: 'success', text: $this->postedToast($message, __('Message sent.')));
    }

    #[IgnoreRepeatedSubmit]
    public function logExternalReply(LogExternalReply $logExternalReply): void
    {
        $conversation = $this->selected;

        abort_if($conversation === null, 404);
        $this->authorize('logExternalReply', $conversation);

        $validated = $this->validateWithFiles('external_attachments', [
            'external_body' => ['required', 'string', 'max:'.self::BODY_MAX_LENGTH],
        ], [
            'external_body.required' => __('Paste or summarize the Registrar\'s reply.'),
        ]);

        $logExternalReply->handle($conversation, Auth::user(), $validated['external_body'], $this->external_key, $this->external_attachments);

        $this->reset('external_body', 'external_attachments');
        $this->external_key = (string) Str::uuid();
        $this->refreshThread();

        $this->js("document.querySelector('dialog[data-modal=\"log-external-reply\"]')?.close()");
        $this->dispatch('modal-close', name: 'log-external-reply');
        Flux::toast(variant: 'success', text: __('Registrar reply logged.'));
    }

    public function retryEmail(int $messageId, QueueCorrespondenceEmail $queueCorrespondenceEmail): void
    {
        $message = CorrespondenceMessage::query()
            ->visibleTo(Auth::user())
            ->where('application_id', $this->application->id)
            ->findOrFail($messageId);

        $this->authorize('retryEmail', $message);

        $queueCorrespondenceEmail->handle($message);
        $this->refreshThread();

        $message->refresh();

        match ($message->email_status) {
            CorrespondenceEmailStatus::Sent => Flux::toast(variant: 'success', text: __('Email sent.')),
            CorrespondenceEmailStatus::Failed => Flux::toast(variant: 'danger', text: (string) $message->email_error),
            default => Flux::toast(text: __('Email queued for sending.')),
        };
    }

    public function render(): View
    {
        return view('livewire.correspondence.thread');
    }

    /**
     * A message of this application the viewer was the sender, To or CC
     * of; null for anything else.
     */
    private function readableMessage(int $messageId): ?CorrespondenceMessage
    {
        return CorrespondenceMessage::query()
            ->readableBy(Auth::user())
            ->where('application_id', $this->application->id)
            ->find($messageId);
    }

    private function forgetComputed(): void
    {
        unset($this->conversations, $this->selected, $this->messages, $this->messageAbilities, $this->replyingTo, $this->forwardStatusLines, $this->gmailNotice, $this->inboxNotice, $this->canRefreshReplies);
    }

    /**
     * Messages in the open conversation addressed to the viewer's role
     * that they did not send themselves become "Seen".
     */
    private function markSeen(): void
    {
        $user = Auth::user();
        $party = CorrespondenceParty::forRole($user->staffRole());

        if ($party === null || $this->selected === null) {
            return;
        }

        CorrespondenceInbox::constrainToUnread(CorrespondenceMessage::query()->where('conversation_id', $this->selected->id), $party, $user)
            ->update(['seen_at' => now(), 'seen_by_id' => $user->id]);
    }

    /**
     * Validate a form with its up-to-three files; files that fail their
     * own rule are dropped from the list so the user can pick again.
     *
     * @param  array<string, mixed>  $rules
     * @param  array<string, string>  $messages
     * @return array<string, mixed>
     */
    private function validateWithFiles(string $filesProperty, array $rules, array $messages): array
    {
        $files = $this->{$filesProperty};
        $fileMessages = [];

        foreach ($this->attachmentMessages($files) as $key => $message) {
            $fileMessages[Str::replaceFirst('attachments.', $filesProperty.'.', $key)] = $message;
        }

        try {
            return $this->validate([
                ...$rules,
                $filesProperty => $this->attachmentsRules(),
                $filesProperty.'.*' => $this->attachmentRules(),
            ], [
                ...$messages,
                ...$fileMessages,
                $filesProperty.'.max' => __('You can attach up to 3 files.'),
            ]);
        } catch (ValidationException $exception) {
            foreach (array_keys($exception->validator->errors()->toArray()) as $key) {
                if (preg_match('/^'.preg_quote($filesProperty, '/').'\.(\d+)$/', (string) $key, $matches)) {
                    unset($files[(int) $matches[1]]);
                }
            }

            $this->{$filesProperty} = array_values($files);

            throw $exception;
        }
    }

    private function postedToast(CorrespondenceMessage $message, string $sentText): string
    {
        return $message->email_status === CorrespondenceEmailStatus::AwaitingGmail
            ? __('Saved. It will be emailed once you connect your Gmail.')
            : $sentText;
    }
}
