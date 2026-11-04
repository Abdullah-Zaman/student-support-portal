<?php

namespace App\Actions\Correspondence;

use App\Actions\Forwarding\ForwardApplication;
use App\Enums\CorrespondenceEmailStatus;
use App\Enums\CorrespondenceParty;
use App\Enums\CorrespondenceType;
use App\Enums\ForwardTarget;
use App\Jobs\SendCorrespondenceEmail;
use App\Models\CorrespondenceMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * "Reply" (to the sender only) and "Reply all" (sender plus every To and
 * CC except the replying person) on one message. The recipients are
 * pre-filled but editable; they follow the forward rules, except that
 * people already on the message may always be kept. The reply is
 * recorded like a forward (one message per To recipient, CC on the Cc
 * line) and emailed from the replier's own Gmail, threaded under the
 * message it answers. The caller authorizes reply / replyAll first.
 */
class ReplyToMessage
{
    public function __construct(private ForwardApplication $forwarding) {}

    /**
     * The recipient picks a reply starts with.
     *
     * @return array{to: array<int, string>, cc: array<int, string>}
     */
    public function defaultRecipients(CorrespondenceMessage $message, User $replier, bool $all): array
    {
        $mine = CorrespondenceParty::forRole($replier->staffRole())?->value;
        $sender = $message->from_party->value;

        if (! $all) {
            return ['to' => [$sender], 'cc' => []];
        }

        $to = collect([$sender, ...$this->toTokens($message)])->reject($mine)->unique()->values();
        $cc = collect($message->cc_recipients ?? [])->reject($mine)->reject(fn (string $token) => $to->contains($token))->unique()->values();

        return ['to' => $to->all(), 'cc' => $cc->all()];
    }

    /**
     * @param  array<int, string>  $toTokens  'hod', 'dean', 'admin_officer', 'registrar' or 'contact:{id}'
     * @param  array<int, string>  $ccTokens
     * @param  array<int, UploadedFile>  $files
     * @return Collection<int, CorrespondenceMessage>
     *
     * @throws ValidationException when a recipient is neither on the message nor one this person may forward to
     */
    public function handle(CorrespondenceMessage $message, User $replier, array $toTokens, array $ccTokens, string $body, string $idempotencyKey, array $files = []): Collection
    {
        $application = $message->application;
        $fromParty = CorrespondenceParty::forRole($replier->staffRole());

        if ($fromParty === null) {
            throw ValidationException::withMessages(['reply_to' => __('Only the Admin Officer, HOD or Dean can reply.')]);
        }

        $this->assertMayAddress($message, $replier, [...$toTokens, ...$ccTokens]);

        $resolved = $this->forwarding->resolveRecipients(
            $application,
            $replier,
            $fromParty,
            ForwardApplication::recipientsFromTokens($toTokens),
            ForwardApplication::recipientsFromTokens($ccTokens),
            $this->tokensOnMessage($message),
        );

        $messages = $this->forwarding->postGroup(
            $application,
            $replier,
            $fromParty,
            $resolved,
            CorrespondenceType::Reply,
            $body,
            $idempotencyKey,
            ['reply_to_id' => $message->id],
            $files,
        );

        $lead = $messages->first();

        if ($lead !== null && $lead->wasRecentlyCreated && $lead->email_status === CorrespondenceEmailStatus::Sending) {
            SendCorrespondenceEmail::dispatch($lead);
        }

        return $messages;
    }

    /**
     * Everyone already on the message (sender, To, CC) may be addressed
     * again; anyone else needs the replier to be allowed to forward the
     * application to them.
     *
     * @param  array<int, string>  $tokens
     *
     * @throws ValidationException
     */
    private function assertMayAddress(CorrespondenceMessage $message, User $replier, array $tokens): void
    {
        $onMessage = $this->tokensOnMessage($message);

        foreach ($tokens as $token) {
            $target = str_starts_with($token, 'contact:') ? ForwardTarget::Office : ForwardTarget::tryFrom($token);

            if ($target === null || (! in_array($token, $onMessage, true) && ! $replier->can('forward', [$message->application, $target]))) {
                throw ValidationException::withMessages(['reply_to' => __('You cannot send this application to one of the chosen recipients.')]);
            }
        }
    }

    /**
     * @return array<int, string>
     */
    private function tokensOnMessage(CorrespondenceMessage $message): array
    {
        return [$message->from_party->value, ...$this->toTokens($message), ...($message->cc_recipients ?? [])];
    }

    /**
     * The To recipients of the email this message went out in, as tokens.
     *
     * @return array<int, string>
     */
    private function toTokens(CorrespondenceMessage $message): array
    {
        return $message->forwardGroupRows()
            ->orderBy('id')
            ->get()
            ->map(fn (CorrespondenceMessage $row) => $row->to_party === CorrespondenceParty::Office
                ? 'contact:'.$row->office_contact_id
                : $row->to_party->value)
            ->unique()
            ->values()
            ->all();
    }
}
