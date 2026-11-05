<?php

namespace App\Actions\Forwarding;

use App\Actions\Correspondence\PostCorrespondence;
use App\Enums\ApplicationEventType;
use App\Enums\CorrespondenceEmailStatus;
use App\Enums\CorrespondenceParty;
use App\Enums\CorrespondenceType;
use App\Enums\ForwardTarget;
use App\Jobs\SendCorrespondenceEmail;
use App\Models\Application;
use App\Models\ApplicationEvent;
use App\Models\CorrespondenceMessage;
use App\Models\Office;
use App\Models\OfficeContact;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ApplicationForwardedForReview;
use App\Notifications\ApplicationForwardedOnward;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Records a forward of an application as one message per recipient, each
 * in the private conversation between the sender and that recipient (who
 * may forward where is the ApplicationPolicy's job; the caller authorizes
 * every recipient first). The status is left unchanged. Each recipient is
 * notified, the student gets a short notice with no note (not when it
 * goes back to the Admin Officer), and the Admin Officers get a neutral
 * notice when others pass it on. One email with every recipient in To
 * and any CC recipients in Cc goes from the sender's own Gmail, or waits
 * until they connect it. CC recipients use the same rules as To; To and
 * CC together are limited to MAX_RECIPIENTS. A CC'd staff member can read
 * the message (once, on the first row), but is not forwarded "to".
 *
 * @phpstan-type ResolvedRecipient array{token: string, target: ForwardTarget, party: CorrespondenceParty, user: User|null, email: string, office: array{}|array{to_email: string}|array{office_contact_id: int, to_name: string, to_designation: string|null, to_office_name: string, to_email: string}}
 */
class ForwardApplication
{
    public const REGISTRAR_EMAIL_SETTING = 'forwarding.registrar_email';

    public const REGISTRAR_NAME_SETTING = 'forwarding.registrar_name';

    public const MAX_RECIPIENTS = 10;

    /**
     * A plain email address that was on a message being replied to but is
     * not a known contact: 'email:name@example.com'. Only accepted in
     * replies, for addresses already on the message.
     */
    public const ADDRESS_TOKEN_PREFIX = 'email:';

    public function __construct(private PostCorrespondence $post) {}

    /**
     * Why a forward to this target is not possible right now (no active
     * HOD or Dean, or no Registrar email), or null when it is.
     */
    public function unavailableReason(Application $application, ForwardTarget $target, ?User $sender = null): ?string
    {
        if ($target === ForwardTarget::Office) {
            if ($this->hasSelectableOffice($application, $sender)) {
                return null;
            }

            return __('No office with an active contact is available to you.');
        }

        $isAvailable = match ($target) {
            ForwardTarget::AdminOfficer => User::adminOfficersInDepartment($application->department_id)->isNotEmpty(),
            ForwardTarget::Hod => User::activeHodForDepartment($application->department_id) !== null,
            ForwardTarget::Dean => User::activeDeanForFaculty($application->department?->faculty_id) !== null,
            ForwardTarget::Registrar => self::registrarEmail() !== null,
        };

        if ($isAvailable) {
            return null;
        }

        return match ($target) {
            ForwardTarget::AdminOfficer => __('No Admin Officer for this department.'),
            ForwardTarget::Hod => __('No active HOD for this department.'),
            ForwardTarget::Dean => __('No active Dean for this faculty.'),
            ForwardTarget::Registrar => __('The Registrar email is not set. Ask the Super Admin to add it in Settings.'),
        };
    }

    private function hasSelectableOffice(Application $application, ?User $sender): bool
    {
        return $sender !== null
            && Office::query()
                ->selectableBy($sender, $application->department_id)
                ->whereHas('contacts', fn ($query) => $query->where('is_active', true))
                ->exists();
    }

    /**
     * Forward to a single recipient.
     *
     * @throws ValidationException when the target has no recipient
     */
    public function handle(Application $application, User $sender, ForwardTarget $target, ?string $note, string $idempotencyKey, ?OfficeContact $contact = null): CorrespondenceMessage
    {
        return $this->handleMany($application, $sender, [['target' => $target, 'contact' => $contact]], $note, $idempotencyKey)->firstOrFail();
    }

    /**
     * Forward to up to MAX_RECIPIENTS recipients (To and CC together) at
     * once: one message per To recipient (each in its own conversation,
     * holding its own copy of the recipient's details), one "forwarded"
     * event, and one email with every To recipient in To and every CC
     * recipient in Cc. Everything is checked before anything is written.
     * Duplicate recipients and duplicate email addresses are dropped, and
     * a CC that is also in To stays in To only.
     *
     * @param  list<array{target: ForwardTarget, contact?: OfficeContact|null}>  $recipients
     * @param  list<array{target: ForwardTarget, contact?: OfficeContact|null}>  $cc
     * @return Collection<int, CorrespondenceMessage> in the order of the recipients
     *
     * @throws ValidationException when there is no recipient, too many, or one is not allowed or available
     */
    public function handleMany(Application $application, User $sender, array $recipients, ?string $note, string $idempotencyKey, array $cc = []): Collection
    {
        $fromParty = CorrespondenceParty::forRole($sender->staffRole());

        if ($fromParty === null) {
            throw ValidationException::withMessages(['forward_recipients' => __('Only the Admin Officer, HOD or Dean can forward.')]);
        }

        $resolved = $this->resolveRecipients($application, $sender, $fromParty, $recipients, $cc);
        $targets = $resolved['to']->pluck('target')->unique()->values();

        $messages = $this->postGroup(
            $application,
            $sender,
            $fromParty,
            $resolved,
            CorrespondenceType::Forward,
            $note,
            $idempotencyKey,
            onLead: fn () => $this->recordForwardOnApplication($application, $sender, $fromParty, $targets, $this->officeNames($resolved['to'])),
        );

        $lead = $messages->first();

        if ($lead === null || ! $lead->wasRecentlyCreated) {
            return $messages;
        }

        foreach ($messages as $forward) {
            $target = ForwardTarget::from($forward->to_party->value);

            if ($target === ForwardTarget::Office) {
                activity()
                    ->causedBy($sender)
                    ->performedOn($forward)
                    ->withProperties(['application_id' => $application->id, 'office' => $forward->to_office_name, 'to_email' => $forward->to_email])
                    ->log('forwarded to office');
            }

            if ($fromParty !== CorrespondenceParty::AdminOfficer && $target !== ForwardTarget::AdminOfficer) {
                Notification::send(User::adminOfficersInDepartment($application->department_id), new ApplicationForwardedOnward($application, $forward));
            }
        }

        foreach ($targets->reject(fn (ForwardTarget $target) => in_array($target, [ForwardTarget::AdminOfficer, ForwardTarget::Office], true)) as $target) {
            $application->student->user->notify(new ApplicationForwardedForReview($application, $target));
        }

        if ($lead->email_status === CorrespondenceEmailStatus::Sending) {
            SendCorrespondenceEmail::dispatch($lead);
        }

        return $messages;
    }

    /**
     * Write one message per To recipient (all sharing one email) with the
     * CC recipients on the Cc line, and queue nothing: the caller sends
     * the one email for the lead row. The first row also carries the CC
     * staff as readers, so each CC person sees the message once.
     *
     * @param  array{to: BaseCollection<int, ResolvedRecipient>, cc: BaseCollection<int, ResolvedRecipient>}  $resolved  see resolveRecipients()
     * @param  array{reply_to_id?: int}  $extra  further message columns
     * @param  array<int, UploadedFile>  $files
     * @param  (Closure(): void)|null  $onLead  further writes that belong with a new first message
     * @return Collection<int, CorrespondenceMessage>
     */
    public function postGroup(Application $application, User $sender, CorrespondenceParty $fromParty, array $resolved, CorrespondenceType $type, ?string $body, string $idempotencyKey, array $extra = [], array $files = [], ?Closure $onLead = null): Collection
    {
        $group = $resolved['to']->count() > 1 ? $idempotencyKey : null;
        $ccStaffIds = $resolved['cc']->map(fn (array $recipient) => $recipient['user']?->id)->filter()->values()->all();
        $ccAddresses = $resolved['cc']->map(fn (array $recipient) => $recipient['email'])->values()->all();
        $ccTokens = $resolved['cc']->map(fn (array $recipient) => $recipient['token'])->values()->all();

        return new Collection($resolved['to']->map(function (array $recipient, int $index) use ($application, $sender, $fromParty, $type, $body, $idempotencyKey, $extra, $files, $onLead, $group, $ccStaffIds, $ccAddresses, $ccTokens) {
            return $this->post->handle($application, $sender, [
                'type' => $type,
                'from_party' => $fromParty,
                'from_user_id' => $sender->id,
                'to_party' => $recipient['party'],
                'to_user_id' => $recipient['user']?->id,
                'to_email' => $recipient['target'] === ForwardTarget::Registrar ? $recipient['email'] : null,
                'forward_group' => $group,
                'cc_emails' => $ccAddresses !== [] ? $ccAddresses : null,
                'cc_recipients' => $ccTokens !== [] ? $ccTokens : null,
                ...$extra,
                ...$recipient['office'],
                'body' => $body,
            ], $index === 0 ? $idempotencyKey : $idempotencyKey.'-'.$index, $files, $index === 0 ? $onLead : null, dispatchEmail: false, alsoVisibleTo: $index === 0 ? $ccStaffIds : []);
        })->all());
    }

    /**
     * 'hod', 'dean', 'admin_officer', 'registrar' or 'contact:{id}' as
     * recipient arrays for handleMany(). An unknown office contact
     * becomes a null contact, which is rejected there.
     *
     * @param  array<int, string>  $tokens
     * @return list<array{target: ForwardTarget, contact: OfficeContact|null, email?: string}>
     */
    public static function recipientsFromTokens(array $tokens): array
    {
        return array_values(array_map(function (string $token): array {
            if (str_starts_with($token, 'contact:')) {
                return ['target' => ForwardTarget::Office, 'contact' => OfficeContact::query()->find((int) substr($token, 8))];
            }

            if (str_starts_with($token, self::ADDRESS_TOKEN_PREFIX)) {
                return ['target' => ForwardTarget::Office, 'contact' => null, 'email' => mb_strtolower(substr($token, strlen(self::ADDRESS_TOKEN_PREFIX)))];
            }

            return ['target' => ForwardTarget::from($token), 'contact' => null];
        }, $tokens));
    }

    /**
     * Check every To and CC recipient (available, allowed for this sender,
     * not the sender's own side) and drop duplicates, before anything is
     * written. A CC already in To is dropped; To and CC together may not
     * exceed MAX_RECIPIENTS.
     *
     * @param  list<array{target: ForwardTarget, contact?: OfficeContact|null, email?: string}>  $recipients
     * @param  array<int, string>  $onMessageTokens  recipients already on the message being replied to; they bypass the forward availability checks
     * @param  list<array{target: ForwardTarget, contact?: OfficeContact|null, email?: string}>  $cc
     * @return array{to: BaseCollection<int, ResolvedRecipient>, cc: BaseCollection<int, ResolvedRecipient>}
     *
     * @throws ValidationException
     */
    public function resolveRecipients(Application $application, User $sender, CorrespondenceParty $fromParty, array $recipients, array $cc = [], array $onMessageTokens = []): array
    {
        $key = fn (array $recipient): string => $recipient['target']->value.':'.($recipient['contact']->id ?? $recipient['email'] ?? '');
        $unique = collect($recipients)->unique($key)->values();
        $uniqueCc = collect($cc)
            ->unique($key)
            ->reject(fn (array $recipient) => $unique->contains(fn (array $to) => $key($to) === $key($recipient)))
            ->values();

        if ($unique->isEmpty()) {
            throw ValidationException::withMessages(['forward_recipients' => __('Choose at least one recipient.')]);
        }

        if ($unique->count() + $uniqueCc->count() > self::MAX_RECIPIENTS) {
            throw ValidationException::withMessages(['forward_recipients' => __('You can forward to at most :max recipients at once.', ['max' => self::MAX_RECIPIENTS])]);
        }

        $to = $unique->map(fn (array $recipient) => $this->resolveRecipient($application, $sender, $fromParty, $recipient, $onMessageTokens))->unique(fn (array $recipient) => mb_strtolower($recipient['email']))->values();
        $toAddresses = $to->map(fn (array $recipient) => mb_strtolower($recipient['email']));
        $ccResolved = $uniqueCc->map(fn (array $recipient) => $this->resolveRecipient($application, $sender, $fromParty, $recipient, $onMessageTokens))
            ->unique(fn (array $recipient) => mb_strtolower($recipient['email']))
            ->reject(fn (array $recipient) => $toAddresses->contains(mb_strtolower($recipient['email'])) || $recipient['user']?->is($sender))
            ->values();

        return ['to' => $to, 'cc' => $ccResolved];
    }

    /**
     * @param  array{target: ForwardTarget, contact?: OfficeContact|null, email?: string}  $recipient
     * @param  array<int, string>  $onMessageTokens
     * @return ResolvedRecipient
     *
     * @throws ValidationException
     */
    private function resolveRecipient(Application $application, User $sender, CorrespondenceParty $fromParty, array $recipient, array $onMessageTokens = []): array
    {
        $target = $recipient['target'];

        if ($target === ForwardTarget::Office && ! isset($recipient['contact']) && isset($recipient['email'])) {
            return $this->resolveAddressRecipient($fromParty, $recipient['email'], $onMessageTokens);
        }

        $isOnMessage = $target === ForwardTarget::Office
            && isset($recipient['contact'])
            && in_array('contact:'.$recipient['contact']->id, $onMessageTokens, true);
        $reason = $isOnMessage ? null : $this->unavailableReason($application, $target, $sender);

        if ($reason !== null) {
            throw ValidationException::withMessages(['forward_recipients' => $reason]);
        }

        $party = CorrespondenceParty::fromForwardTarget($target);

        if (! $fromParty->canConverseWith($party)) {
            throw ValidationException::withMessages(['forward_recipients' => __('You cannot forward an application to yourself.')]);
        }

        $office = $target === ForwardTarget::Office ? $this->officeAttributes($sender, $application, $recipient['contact'] ?? null, $isOnMessage) : [];
        $user = $this->post->recipientFor($application, $party, $fromParty);

        return [
            'token' => isset($office['office_contact_id']) ? 'contact:'.$office['office_contact_id'] : $target->value,
            'target' => $target,
            'party' => $party,
            'user' => $user,
            'email' => $this->emailFor($target, $user, $office),
            'office' => $office,
        ];
    }

    /**
     * An address that was on the message being replied to, kept as a
     * plain Office recipient with just its email.
     *
     * @param  array<int, string>  $onMessageTokens
     * @return ResolvedRecipient
     *
     * @throws ValidationException when the address was not on the message
     */
    private function resolveAddressRecipient(CorrespondenceParty $fromParty, string $email, array $onMessageTokens): array
    {
        $token = self::ADDRESS_TOKEN_PREFIX.$email;

        if (! in_array($token, $onMessageTokens, true) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['forward_recipients' => __('You cannot send this application to one of the chosen recipients.')]);
        }

        if (! $fromParty->canConverseWith(CorrespondenceParty::Office)) {
            throw ValidationException::withMessages(['forward_recipients' => __('You cannot forward an application to yourself.')]);
        }

        return [
            'token' => $token,
            'target' => ForwardTarget::Office,
            'party' => CorrespondenceParty::Office,
            'user' => null,
            'email' => $email,
            'office' => ['to_email' => $email],
        ];
    }

    /**
     * @param  array{to_email?: string}  $office
     */
    private function emailFor(ForwardTarget $target, ?User $user, array $office): string
    {
        return match (true) {
            $user !== null => $user->mail_to_email ?? $user->email,
            $target === ForwardTarget::Registrar => (string) self::registrarEmail(),
            default => (string) ($office['to_email'] ?? ''),
        };
    }

    /**
     * The distinct office names (never contact names or emails) among the
     * To recipients, for the student's timeline.
     *
     * @param  BaseCollection<int, ResolvedRecipient>  $recipients
     * @return list<string>
     */
    private function officeNames(BaseCollection $recipients): array
    {
        return array_values(
            $recipients
                ->map(fn (array $recipient) => $recipient['office']['to_office_name'] ?? null)
                ->filter()
                ->unique()
                ->all()
        );
    }

    /**
     * The application's "with …" marker and the one forwarded event. The
     * student sees every forward (naming only the roles and offices)
     * unless it only goes back to the Admin Officer.
     *
     * @param  BaseCollection<int, ForwardTarget>  $targets
     * @param  list<string>  $officeNames
     */
    private function recordForwardOnApplication(Application $application, User $sender, CorrespondenceParty $fromParty, BaseCollection $targets, array $officeNames = []): void
    {
        $marker = $targets->first(fn (ForwardTarget $target) => ! in_array($target, [ForwardTarget::AdminOfficer, ForwardTarget::Office], true));

        if ($marker !== null || $targets->contains(ForwardTarget::AdminOfficer)) {
            $application->update(['forwarded_to' => $marker]);
        }

        ApplicationEvent::create([
            'application_id' => $application->id,
            'user_id' => $sender->id,
            'event_type' => ApplicationEventType::Forwarded,
            'from_value' => $fromParty->value,
            'to_value' => $targets->map(fn (ForwardTarget $target) => $target->value)->implode(','),
            'meta' => $officeNames !== [] ? ['offices' => $officeNames] : null,
            'visible_to_student' => $targets->contains(fn (ForwardTarget $target) => $target !== ForwardTarget::AdminOfficer),
        ]);
    }

    /**
     * The chosen contact, as a copy of its name, designation, email and
     * office so later edits never change the record. The contact must be
     * active, in an active office of the application's department that
     * this sender may use.
     *
     * @return array{office_contact_id: int, to_name: string, to_designation: string|null, to_office_name: string, to_email: string}
     *
     * @throws ValidationException
     */
    private function officeAttributes(User $sender, Application $application, ?OfficeContact $contact, bool $isOnMessage = false): array
    {
        $offices = $isOnMessage
            ? Office::query()->where('department_id', $application->department_id)->where('is_active', true)
            : Office::query()->selectableBy($sender, $application->department_id);
        $office = $contact?->is_active ? $offices->whereKey($contact->office_id)->first() : null;

        if ($contact === null || $office === null) {
            throw ValidationException::withMessages(['forward_recipients' => __('Choose an available office and contact.')]);
        }

        if ($contact->isDemo()) {
            throw ValidationException::withMessages(['forward_recipients' => __(':name is a demo contact and cannot receive forwards. Choose a real contact.', ['name' => $contact->name])]);
        }

        return [
            'office_contact_id' => $contact->id,
            'to_name' => $contact->name,
            'to_designation' => $contact->designation,
            'to_office_name' => $office->name,
            'to_email' => $contact->email,
        ];
    }

    /**
     * The Registrar's name as set by the Super Admin, or null when empty.
     */
    public static function registrarName(): ?string
    {
        $name = trim((string) Setting::get(self::REGISTRAR_NAME_SETTING));

        return $name !== '' ? $name : null;
    }

    public static function registrarEmail(): ?string
    {
        $email = trim((string) Setting::get(self::REGISTRAR_EMAIL_SETTING));

        return $email !== '' ? $email : null;
    }
}
