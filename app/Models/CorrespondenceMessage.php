<?php

namespace App\Models;

use App\Actions\Forwarding\ForwardApplication;
use App\Enums\CorrespondenceEmailStatus;
use App\Enums\CorrespondenceParty;
use App\Enums\CorrespondenceType;
use App\Enums\RemarkType;
use Database\Factories\CorrespondenceMessageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One message of a private staff conversation on an application: a
 * forward, a reply, an HOD/Dean remark or a Registrar reply logged by
 * the HOD or Dean. Only the conversation's two participants may read it.
 *
 * @property int $application_id
 * @property int|null $conversation_id
 * @property CorrespondenceType $type
 * @property int $author_id
 * @property CorrespondenceParty $from_party
 * @property int|null $from_user_id
 * @property string|null $from_email
 * @property CorrespondenceParty $to_party
 * @property int|null $to_user_id
 * @property string|null $to_email
 * @property int|null $office_contact_id
 * @property string|null $to_name
 * @property string|null $to_designation
 * @property string|null $to_office_name
 * @property RemarkType|null $remark_type
 * @property string|null $body
 * @property CorrespondenceEmailStatus $email_status
 * @property int $email_attempts
 * @property string|null $email_error
 * @property Carbon|null $emailed_at
 * @property string|null $rfc_message_id
 * @property string|null $gmail_message_id
 * @property string|null $gmail_thread_id
 * @property string $idempotency_key
 * @property string|null $forward_group
 * @property Carbon|null $seen_at
 * @property int|null $seen_by_id
 * @property bool $is_imported
 * @property string|null $subject
 * @property array<int, string>|null $to_emails
 * @property array<int, string>|null $cc_emails
 * @property array<int, string>|null $cc_recipients
 * @property int|null $reply_to_id
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 */
class CorrespondenceMessage extends Model
{
    /** @use HasFactory<CorrespondenceMessageFactory> */
    use HasFactory, LogsActivity;

    const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::saved(fn () => Application::forgetForwardedIds());
        static::deleted(fn () => Application::forgetForwardedIds());
    }

    protected $fillable = [
        'application_id',
        'conversation_id',
        'type',
        'author_id',
        'from_party',
        'from_user_id',
        'from_email',
        'to_party',
        'to_user_id',
        'to_email',
        'office_contact_id',
        'to_name',
        'to_designation',
        'to_office_name',
        'remark_type',
        'body',
        'email_status',
        'email_attempts',
        'email_error',
        'emailed_at',
        'rfc_message_id',
        'gmail_message_id',
        'gmail_thread_id',
        'idempotency_key',
        'forward_group',
        'seen_at',
        'seen_by_id',
        'is_imported',
        'subject',
        'to_emails',
        'cc_emails',
        'cc_recipients',
        'reply_to_id',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'is_imported' => 'boolean',
            'to_emails' => 'array',
            'cc_emails' => 'array',
            'cc_recipients' => 'array',
            'sent_at' => 'datetime',
            'type' => CorrespondenceType::class,
            'from_party' => CorrespondenceParty::class,
            'to_party' => CorrespondenceParty::class,
            'remark_type' => RemarkType::class,
            'email_status' => CorrespondenceEmailStatus::class,
            'emailed_at' => 'datetime',
            'seen_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['application_id', 'conversation_id', 'type', 'from_party', 'to_party', 'office_contact_id', 'to_email', 'remark_type', 'email_status'])
            ->logOnlyDirty();
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return BelongsTo<CorrespondenceConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(CorrespondenceConversation::class, 'conversation_id');
    }

    /**
     * Messages in conversations the staff member takes part in.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return self::constrainToReadable(
            $query->whereIn('conversation_id', CorrespondenceConversation::query()->visibleTo($user)->select('correspondence_conversations.id')),
            $user,
        );
    }

    /**
     * Only messages the staff member may read: those they were the
     * sender, To or CC of (a row in correspondence_message_participants),
     * never anything merely in the same conversation. With no user (a
     * queue or console context) nothing is readable.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function constrainToReadable(Builder $query, ?User $user): Builder
    {
        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereExists(fn ($participants) => $participants
            ->selectRaw('1')
            ->from('correspondence_message_participants')
            ->whereColumn('correspondence_message_participants.correspondence_message_id', 'correspondence_messages.id')
            ->where('correspondence_message_participants.user_id', $user->id));
    }

    /**
     * Messages the staff member may read (see constrainToReadable).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeReadableBy(Builder $query, User $user): Builder
    {
        return self::constrainToReadable($query, $user);
    }

    /**
     * The portal staff the message was from or addressed to (sender, To,
     * CC): the only ones who may read it.
     *
     * @return BelongsToMany<User, $this>
     */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'correspondence_message_participants', 'correspondence_message_id', 'user_id')
            ->withPivot('gmail_message_id')
            ->withTimestamps();
    }

    /**
     * Who wrote it in the portal: the sender, or for a logged Registrar
     * reply the Admin Officer who logged it.
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seen_by_id');
    }

    /**
     * The message this one answers (Reply / Reply all), if any.
     *
     * @return BelongsTo<self, $this>
     */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    /**
     * @return HasMany<CorrespondenceAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(CorrespondenceAttachment::class);
    }

    /**
     * Every row of the forward this message belongs to (all recipients
     * of one multi-recipient forward, including this one); just this
     * message when it is not part of a group. They go out as one email.
     *
     * @return Builder<self>
     */
    public function forwardGroupRows(): Builder
    {
        return self::query()
            ->with('recipient')
            ->when(
                $this->forward_group !== null,
                fn (Builder $query) => $query->where('application_id', $this->application_id)->where('forward_group', $this->forward_group),
                fn (Builder $query) => $query->whereKey($this->getKey()),
            );
    }

    /**
     * The other side of this message, seen from the given party.
     */
    public function counterpartOf(CorrespondenceParty $party): CorrespondenceParty
    {
        return $this->from_party === $party ? $this->to_party : $this->from_party;
    }

    /**
     * The sender's name, or the Registrar's email for a logged reply.
     */
    public function senderName(): string
    {
        if ($this->from_user_id !== null) {
            return $this->sender->name;
        }

        return $this->from_email ?? $this->from_party->label();
    }

    /**
     * Every To address of an imported email; rows stored before to_emails
     * existed fall back to their single to_email.
     *
     * @return array<int, string>
     */
    public function allToEmails(): array
    {
        if ($this->to_emails !== null && $this->to_emails !== []) {
            return $this->to_emails;
        }

        return $this->to_email !== null ? [$this->to_email] : [];
    }

    public function recipientName(): string
    {
        if ($this->to_user_id !== null) {
            return $this->recipient->name;
        }

        if ($this->to_name !== null) {
            return $this->to_name.($this->to_office_name !== null ? ' ('.$this->to_office_name.')' : '');
        }

        if ($this->to_party === CorrespondenceParty::Registrar) {
            return ForwardApplication::registrarName() ?? __($this->to_party->label());
        }

        return __($this->to_party->label());
    }
}
