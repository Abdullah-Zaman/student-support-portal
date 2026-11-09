<?php

namespace App\Models;

use App\Enums\CorrespondenceParty;
use App\Models\Concerns\HasUlid;
use App\Support\Correspondence\AddressNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;

/**
 * A private staff conversation between two parties on one application:
 * Admin Officer Ã¢â€ â€ HOD, Admin Officer Ã¢â€ â€ Dean, HOD Ã¢â€ â€ Dean, HOD Ã¢â€ â€ Registrar
 * or Dean Ã¢â€ â€ Registrar. Only the two parties' portal users can read it;
 * the Registrar is email-only. Every read goes through visibleTo().
 *
 * @property string $ulid
 * @property int $application_id
 * @property CorrespondenceParty $party_a
 * @property CorrespondenceParty $party_b
 */
class CorrespondenceConversation extends Model
{
    use HasUlid;

    protected $fillable = ['application_id', 'party_a', 'party_b'];

    /** Set by withTitles(); never stored. */
    public ?string $resolvedTitle = null;

    public ?int $resolvedTitleViewerId = null;

    protected function casts(): array
    {
        return [
            'party_a' => CorrespondenceParty::class,
            'party_b' => CorrespondenceParty::class,
        ];
    }

    /**
     * Find or start the conversation between two parties on an application.
     */
    public static function between(int $applicationId, CorrespondenceParty $first, CorrespondenceParty $second): self
    {
        [$a, $b] = $first->order() <= $second->order() ? [$first, $second] : [$second, $first];
        $attributes = ['application_id' => $applicationId, 'party_a' => $a, 'party_b' => $b];

        try {
            return self::query()->firstOrCreate($attributes);
        } catch (UniqueConstraintViolationException) {
            return self::query()->where($attributes)->firstOrFail();
        }
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class)->withoutGlobalScopes();
    }

    /**
     * @return HasMany<CorrespondenceMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(CorrespondenceMessage::class, 'conversation_id');
    }

    /**
     * The latest message the signed-in staff member may read (an imported
     * email is skipped unless they were on it).
     *
     * @return HasOne<CorrespondenceMessage, $this>
     */
    public function latestMessage(): HasOne
    {
        $viewer = Auth::user();

        return $this->hasOne(CorrespondenceMessage::class, 'conversation_id')->ofMany(
            ['id' => 'max'],
            fn (Builder $query) => CorrespondenceMessage::constrainToReadable($query, $viewer),
        );
    }

    /**
     * Conversations holding at least one message the staff member may
     * read (see CorrespondenceMessage::constrainToReadable), on an
     * application in their department (or, for a Dean, faculty). The
     * Super Admin has no party, so sees none.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $party = CorrespondenceParty::forRole($user->staffRole());

        if ($party === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->inScopeOf($user)
            ->whereHas('messages', fn (Builder $messages) => CorrespondenceMessage::constrainToReadable($messages, $user));
    }

    /**
     * Conversations on an application in the staff member's department
     * (or, for a Dean, faculty). Does not check message access.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInScopeOf(Builder $query, User $user): Builder
    {
        $party = CorrespondenceParty::forRole($user->staffRole());

        if ($party === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('application', fn (Builder $application) => $party === CorrespondenceParty::Dean
            ? $application->whereHas('department', fn (Builder $department) => $department->where('faculty_id', $user->faculty_id))
            : $application->where('applications.department_id', $user->department_id));
    }

    public function isParticipant(User $user): bool
    {
        return self::query()->whereKey($this->getKey())->visibleTo($user)->exists();
    }

    public function involves(CorrespondenceParty $party): bool
    {
        return $this->party_a === $party || $this->party_b === $party;
    }

    /**
     * The side that is not the given party.
     */
    public function counterpartOf(CorrespondenceParty $party): CorrespondenceParty
    {
        return $this->party_a === $party ? $this->party_b : $this->party_a;
    }

    public function isExternal(): bool
    {
        return $this->party_a->isExternal() || $this->party_b->isExternal();
    }

    public function isWithRegistrar(): bool
    {
        return $this->involves(CorrespondenceParty::Registrar);
    }

    /**
     * Gmail-style title: the distinct senders of the messages this viewer
     * can read, in order of first appearance, with the viewer as "me".
     * Lists should call withTitles() first so no query runs per row.
     */
    public function titleFor(User $viewer): string
    {
        if ($this->resolvedTitle === null || $this->resolvedTitleViewerId !== $viewer->id) {
            /** @var EloquentCollection<int, self> $single */
            $single = new EloquentCollection([$this]);
            self::withTitles($single, $viewer);
        }

        return (string) $this->resolvedTitle;
    }

    /**
     * Resolve the titles of all the given conversations with one query for
     * their readable messages and one name lookup. Senders are named like
     * the To/CC lines: staff by role, office contacts by name, unknown
     * addresses as they are.
     *
     * @param  EloquentCollection<int, self>  $conversations  with application.student.user loaded
     */
    public static function withTitles(EloquentCollection $conversations, User $viewer): void
    {
        if ($conversations->isEmpty()) {
            return;
        }

        $messages = CorrespondenceMessage::query()
            ->whereIn('conversation_id', $conversations->modelKeys())
            ->readableBy($viewer)
            ->orderBy('id')
            ->get(['id', 'conversation_id', 'from_user_id', 'from_party', 'from_email'])
            ->groupBy('conversation_id');

        $names = app(AddressNames::class)->for(
            $conversations->map->application->filter()->unique('id'),
            $messages->flatten(1)->whereNull('from_user_id')->pluck('from_email')->all(),
        );

        foreach ($conversations as $conversation) {
            $senders = ($messages[$conversation->id] ?? collect())
                ->map(fn (CorrespondenceMessage $message): string => match (true) {
                    $message->from_user_id === $viewer->id => __('me'),
                    $message->from_email !== null && $message->from_email !== '' => $names[mb_strtolower(trim($message->from_email))] ?? $message->from_email,
                    default => __($message->from_party->label()),
                })
                ->unique()
                ->values();

            $conversation->resolvedTitleViewerId = $viewer->id;
            $conversation->resolvedTitle = $senders->isEmpty()
                ? __($conversation->party_a->label()).' Ã¢â€ â€ '.__($conversation->party_b->label())
                : $senders->implode(', ');
        }
    }
}
