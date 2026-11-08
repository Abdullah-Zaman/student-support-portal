<?php

namespace App\Models;

use App\Enums\ApplicationEventType;
use App\Enums\ApplicationPriority;
use App\Enums\ApplicationStatus;
use App\Enums\CorrespondenceParty;
use App\Enums\CorrespondenceType;
use App\Enums\ForwardTarget;
use App\Enums\MessageType;
use App\Enums\RoleName;
use App\Models\Concerns\ScopedToAdminDepartment;
use App\Support\ApplicationStatsRollup;
use App\Support\ClosedApplications;
use App\Support\StudentReopen;
use Carbon\CarbonInterface;
use Database\Factories\ApplicationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property ApplicationStatus $status
 * @property ApplicationPriority $priority
 * @property ForwardTarget|null $forwarded_to
 * @property int $department_id
 * @property CarbonInterface|null $finished_at
 * @property CarbonInterface|null $reopen_until
 * @property CarbonInterface|null $resolved_at
 * @property CarbonInterface|null $closed_at
 */
class Application extends Model
{
    /** @use HasFactory<ApplicationFactory> */
    use HasFactory, LogsActivity, ScopedToAdminDepartment;

    protected $fillable = [
        'application_no',
        'student_id',
        'department_id',
        'category_id',
        'subject',
        'body',
        'semester_at_submission',
        'priority',
        'status',
        'forwarded_to',
        'resolution_note',
        'rejection_reason',
        'resolved_at',
        'closed_at',
        'finished_at',
        'reopen_until',
    ];

    protected function casts(): array
    {
        return [
            'priority' => ApplicationPriority::class,
            'status' => ApplicationStatus::class,
            'forwarded_to' => ForwardTarget::class,
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
            'finished_at' => 'datetime',
            'reopen_until' => 'datetime',
        ];
    }

    /**
     * finished_at follows the status: stamped when the application moves
     * into closed, resolved or rejected, cleared when it goes back to an
     * open status. An explicitly assigned value is kept.
     */
    protected static function booted(): void
    {
        static::saving(function (self $application) {
            if ($application->isDirty('status') && ! $application->isDirty('finished_at')) {
                $application->finished_at = $application->status->isFinished() ? now() : null;
            }
        });

        static::created(fn (self $application) => ApplicationStatsRollup::applicationCreated($application));
        static::updated(fn (self $application) => ApplicationStatsRollup::applicationUpdated($application));
        static::deleted(fn (self $application) => ApplicationStatsRollup::applicationDeleted($application));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'priority'])->logOnlyDirty();
    }

    /**
     * Create an application numbered {DEPARTMENT_CODE}-{YEAR}-{sequence}, with
     * a per-department, per-year sequence taken under a row lock inside the
     * transaction so numbering never races.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function createWithApplicationNumber(array $attributes): self
    {
        return DB::transaction(function () use ($attributes) {
            $attributes['application_no'] = ApplicationCounter::nextApplicationNumber(
                (int) $attributes['department_id'],
                now()->year,
            );

            return static::create($attributes);
        });
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<ApplicationCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ApplicationCategory::class, 'category_id');
    }

    /**
     * @return HasMany<ApplicationMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ApplicationMessage::class);
    }

    /**
     * @return HasMany<ApplicationAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(ApplicationAttachment::class);
    }

    /**
     * @return HasMany<ApplicationEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ApplicationEvent::class);
    }

    /**
     * Each staff member's own "Keep visible" choice. Always constrain by
     * user_id: one person's row must never reach another person.
     *
     * @return HasMany<ApplicationClosedVisibility, $this>
     */
    public function closedVisibility(): HasMany
    {
        return $this->hasMany(ApplicationClosedVisibility::class);
    }

    /**
     * @return HasMany<InternalNote, $this>
     */
    public function internalNotes(): HasMany
    {
        return $this->hasMany(InternalNote::class);
    }

    /**
     * Staff-only correspondence thread (forwards, replies, remarks,
     * logged Registrar replies). Never load this in a student view.
     *
     * @return HasMany<CorrespondenceMessage, $this>
     */
    public function correspondence(): HasMany
    {
        return $this->hasMany(CorrespondenceMessage::class);
    }

    /**
     * Private staff conversations. Always read them through
     * CorrespondenceConversation::visibleTo().
     *
     * @return HasMany<CorrespondenceConversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(CorrespondenceConversation::class);
    }

    /**
     * Forwards in the correspondence thread. Staff-only.
     *
     * @return HasMany<CorrespondenceMessage, $this>
     */
    public function forwards(): HasMany
    {
        return $this->correspondence()->where('type', CorrespondenceType::Forward);
    }

    /**
     * HOD/Dean remarks in the correspondence thread. Staff-only.
     *
     * @return HasMany<CorrespondenceMessage, $this>
     */
    public function remarks(): HasMany
    {
        return $this->correspondence()->where('type', CorrespondenceType::Remark);
    }

    /**
     * @return HasOne<CorrespondenceMessage, $this>
     */
    public function latestCorrespondence(): HasOne
    {
        return $this->hasOne(CorrespondenceMessage::class)->latestOfMany('id');
    }

    /**
     * The latest correspondence message to or from the Admin Officer,
     * for the "With HOD · awaiting reply" / "HOD replied" list badges.
     *
     * @return HasOne<CorrespondenceMessage, $this>
     */
    public function latestAdminCorrespondence(): HasOne
    {
        return $this->hasOne(CorrespondenceMessage::class)->ofMany(
            ['id' => 'max'],
            fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('from_party', CorrespondenceParty::AdminOfficer)
                ->orWhere('to_party', CorrespondenceParty::AdminOfficer)),
        );
    }

    /**
     * The department's last word to the student on a resolved, rejected or
     * closed application: the resolution note, the rejection reason, or
     * the message typed while closing (an admin message sent in the ten
     * minutes up to the closure, else the earlier resolution note). Null
     * for an application that is still open; a null body means the
     * department added no message.
     *
     * @return array{label: string, body: string|null, at: CarbonInterface|null}|null
     */
    public function finalMessage(): ?array
    {
        return match ($this->status) {
            ApplicationStatus::Resolved => $this->finalNote(__('Resolution note'), $this->resolution_note, $this->resolved_at),
            ApplicationStatus::Rejected => $this->finalNote(
                __('Rejection reason'),
                $this->rejection_reason,
                $this->events()->where('event_type', ApplicationEventType::Rejected)->latest('id')->value('created_at'),
            ),
            ApplicationStatus::Closed => $this->closingMessage(),
            default => null,
        };
    }

    /**
     * @return array{label: string, body: string|null, at: CarbonInterface|null}
     */
    private function closingMessage(): array
    {
        $closedAt = Date::parse($this->closed_at ?? $this->updated_at);

        $message = $this->messages()
            ->where('type', MessageType::Message)
            ->whereBetween('created_at', [$closedAt->copy()->subMinutes(10), $closedAt->copy()->addMinute()])
            ->latest('id')
            ->first();

        if ($message !== null) {
            return ['label' => __('Closing message'), 'body' => $message->body, 'at' => $message->created_at];
        }

        return $this->finalNote(__('Resolution note'), $this->resolution_note, $this->resolved_at);
    }

    /**
     * @return array{label: string, body: string|null, at: CarbonInterface|null}
     */
    private function finalNote(string $label, ?string $body, mixed $at): array
    {
        $body = filled($body) ? $body : null;

        return ['label' => $label, 'body' => $body, 'at' => $body !== null && $at !== null ? Date::parse($at) : null];
    }

    /**
     * Closed and rejected applications are final: no more messages,
     * forwards or remarks.
     */
    public function isFinal(): bool
    {
        return in_array($this->status, [ApplicationStatus::Closed, ApplicationStatus::Rejected], true);
    }

    /**
     * Closed, resolved and rejected applications.
     *
     * @param  Builder<Application>  $query
     * @return Builder<Application>
     */
    public function scopeFinished(Builder $query): Builder
    {
        return $query->whereIn($query->qualifyColumn('status'), ApplicationStatus::finished());
    }

    /**
     * Applications that are still being worked on.
     *
     * @param  Builder<Application>  $query
     * @return Builder<Application>
     */
    public function scopeUnfinished(Builder $query): Builder
    {
        return $query->whereNotIn($query->qualifyColumn('status'), ApplicationStatus::finished());
    }

    /**
     * Whether the student may still reopen this application: only a
     * resolved or closed one (never rejected), and only before the
     * deadline.
     */
    public function isReopenableByStudent(): bool
    {
        $deadline = $this->studentReopenDeadline();

        return $deadline !== null && now()->lt($deadline);
    }

    /**
     * The last moment the student may reopen: the extended date staff set
     * on the application, else finished_at plus the reopen days setting.
     * Null for an application that is not resolved or closed.
     */
    public function studentReopenDeadline(): ?CarbonInterface
    {
        if (! in_array($this->status, [ApplicationStatus::Resolved, ApplicationStatus::Closed], true) || $this->finished_at === null) {
            return null;
        }

        return $this->reopen_until ?? $this->finished_at->copy()->addDays(StudentReopen::days());
    }

    /**
     * Finished applications still inside this staff member's visible
     * window: their own "Keep visible" date when they set one, else
     * finished_at plus the staff default.
     *
     * @param  Builder<Application>  $query
     * @return Builder<Application>
     */
    public function scopeRecentlyClosedFor(Builder $query, User $staff): Builder
    {
        $own = fn (QueryBuilder $visibility) => $visibility
            ->select(DB::raw(1))
            ->from('application_closed_visibility')
            ->whereColumn('application_closed_visibility.application_id', $query->qualifyColumn('id'))
            ->where('application_closed_visibility.user_id', $staff->id);

        return $query->finished()->where(fn (Builder $window) => $window
            ->whereExists(fn ($visibility) => $own($visibility)->where('application_closed_visibility.visible_until', '>', now()))
            ->orWhere(fn (Builder $default) => $default
                ->whereNotExists($own)
                ->where($query->qualifyColumn('finished_at'), '>', now()->subDays(ClosedApplications::staffDays()))));
    }

    /**
     * A student's own finished applications inside the dashboard window.
     *
     * @param  Builder<Application>  $query
     * @return Builder<Application>
     */
    public function scopeRecentlyClosedForStudent(Builder $query): Builder
    {
        return $query->finished()
            ->where($query->qualifyColumn('finished_at'), '>', now()->subDays(ClosedApplications::studentDays()));
    }

    /**
     * When this finished application leaves the given staff member's
     * "Recently closed" tab. Pass their own visibility row, if any.
     */
    public function closedVisibleUntil(?ApplicationClosedVisibility $own): ?CarbonInterface
    {
        if ($own !== null) {
            return $own->visible_until;
        }

        return $this->finished_at?->copy()->addDays(ClosedApplications::staffDays());
    }

    /**
     * Application ids with a message to the party or readable by the
     * reviewer, as two index-friendly selects joined by a union.
     *
     * @return list<int>
     */
    private static function forwardedApplicationIdsQuery(CorrespondenceParty $party, User $reviewer): array
    {
        $addressed = CorrespondenceMessage::query()
            ->select('application_id')
            ->where('to_party', $party);

        $readable = CorrespondenceMessage::query()
            ->select('correspondence_messages.application_id')
            ->join('correspondence_message_participants', 'correspondence_message_participants.correspondence_message_id', '=', 'correspondence_messages.id')
            ->where('correspondence_message_participants.user_id', $reviewer->id);

        return self::$forwardedIdsMemo[$party->value.'|'.$reviewer->id] ??= array_values($addressed->union($readable)->pluck('application_id')->map(fn (mixed $id): int => (int) $id)->unique()->all());
    }

    /**
     * Forwarded ids already looked up in this request, so a dashboard
     * with several counts reads them once. Cleared whenever a
     * correspondence message is saved or deleted.
     *
     * @var array<string, list<int>>
     */
    private static array $forwardedIdsMemo = [];

    public static function forgetForwardedIds(): void
    {
        self::$forwardedIdsMemo = [];
    }

    /**
     * Applications forwarded to the given HOD or Dean: an HOD sees those
     * forwarded to the HOD of their own department, a Dean those
     * forwarded to the Dean from a department of their own faculty. Any
     * other user gets no rows.
     *
     * @param  Builder<Application>  $query
     * @return Builder<Application>
     */
    public function scopeForwardedTo(Builder $query, User $reviewer): Builder
    {
        $party = $reviewer->hasRole(RoleName::Dean->value) ? CorrespondenceParty::Dean : CorrespondenceParty::Hod;

        return $query->withinReviewerScope($reviewer)
            ->whereIn($query->qualifyColumn('id'), self::forwardedApplicationIdsQuery($party, $reviewer));
    }

    /**
     * Applications of the HOD's department or of the Dean's faculty; no
     * rows for anyone else. The forward lookup is separate (forwardedTo).
     *
     * @param  Builder<Application>  $query
     * @return Builder<Application>
     */
    public function scopeWithinReviewerScope(Builder $query, User $reviewer): Builder
    {
        if ($reviewer->hasRole(RoleName::Hod->value) && $reviewer->department_id !== null) {
            return $query->where($query->qualifyColumn('department_id'), $reviewer->department_id);
        }

        if ($reviewer->hasRole(RoleName::Dean->value) && $reviewer->faculty_id !== null) {
            return $query->whereIn($query->qualifyColumn('department_id'), Department::query()->select('id')->where('faculty_id', $reviewer->faculty_id));
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Applications with a private conversation the given staff member
     * takes part in. Anyone else (including the Super Admin) gets no rows.
     *
     * @param  Builder<Application>  $query
     * @return Builder<Application>
     */
    public function scopeWithCorrespondenceFor(Builder $query, User $staff): Builder
    {
        return $query->whereHas('conversations', fn (Builder $conversations) => $conversations->visibleTo($staff));
    }

    public function isForwardedTo(User $reviewer): bool
    {
        return self::query()->whereKey($this->getKey())->forwardedTo($reviewer)->exists();
    }

    /**
     * Student responses the admin hasn't opened this application to see
     * yet — drives the "New response" badge and dashboard attention list.
     *
     * @return HasMany<ApplicationMessage, $this>
     */
    public function unreadStudentResponses(): HasMany
    {
        return $this->messages()
            ->where('type', MessageType::StudentResponse->value)
            ->whereNull('read_at');
    }

    /**
     * Orders by priority severity (low < normal < high < urgent) using a
     * portable CASE expression, since priority is stored as a string and
     * MySQL's FIELD() has no SQLite equivalent (used in tests).
     *
     * @param  Builder<Application>  $query
     * @return Builder<Application>
     */
    public function scopeOrderByPrioritySeverity(Builder $query, string $direction = 'desc'): Builder
    {
        $direction = $direction === 'asc' ? 'asc' : 'desc';

        return $query->orderByRaw(
            "CASE priority WHEN 'low' THEN 1 WHEN 'normal' THEN 2 WHEN 'high' THEN 3 WHEN 'urgent' THEN 4 END {$direction}",
        );
    }
}
