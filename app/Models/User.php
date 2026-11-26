<?php

namespace App\Models;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Concerns\HasUlid;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use App\Support\Mail\MailFailure;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;
use Throwable;

/**
 * @property int $id
 * @property string $ulid
 * @property int|null $department_id
 * @property int|null $faculty_id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $has_password
 * @property Carbon|null $invited_at
 * @property Carbon|null $invitation_expires_at
 * @property Carbon|null $invitation_accepted_at
 * @property string|null $invitation_token_hash
 * @property string|null $avatar_path
 * @property Carbon|null $avatar_updated_at
 * @property UserStatus $status
 * @property string|null $email_signature
 * @property string|null $mail_to_email
 * @property bool $is_test
 * @property bool $mailbox_enabled
 * @property Carbon|null $last_login_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'greet_as', 'email', 'password', 'department_id', 'faculty_id', 'status', 'email_verified_at', 'email_signature'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, HasUlid, LogsActivity, Notifiable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'has_password' => true,
        'mailbox_enabled' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'has_password' => 'boolean',
            'status' => UserStatus::class,
            'is_test' => 'boolean',
            'mailbox_enabled' => 'boolean',
            'last_login_at' => 'datetime',
            'invited_at' => 'datetime',
            'invitation_expires_at' => 'datetime',
            'invitation_accepted_at' => 'datetime',
            'avatar_updated_at' => 'datetime',
        ];
    }

    /**
     * Last line of defence: no code path can save the mailbox switch as on
     * for a user whose role cannot have a mailbox.
     */
    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ($user->mailbox_enabled && $user->isDirty('mailbox_enabled') && ! $user->isMailboxEligible()) {
                throw new LogicException('This account cannot have a mailbox.');
            }
        });
    }

    /**
     * Whether this user's role may have the mailbox: one of the roles in
     * config/mailbox.php, and never an Admin Officer, Super Admin or student.
     */
    public function isMailboxEligible(): bool
    {
        if ($this->hasAnyRole([RoleName::AdminOfficer->value, RoleName::SuperAdmin->value, RoleName::Student->value])) {
            return false;
        }

        return $this->hasAnyRole((array) config('mailbox.eligible_roles', []));
    }

    /**
     * The mailbox is switched on for this user, their role is still
     * eligible and the account is active.
     */
    public function canUseMailbox(): bool
    {
        return $this->mailbox_enabled
            && $this->status === UserStatus::Active
            && $this->isMailboxEligible();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'status', 'department_id', 'faculty_id'])
            ->logOnlyDirty();
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * A Dean's faculty. Other users have none.
     *
     * @return BelongsTo<Faculty, $this>
     */
    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    /**
     * The user's staff role that matters for forwarding and for which
     * portal they use. Null for students.
     */
    public function staffRole(): ?RoleName
    {
        foreach ([RoleName::SuperAdmin, RoleName::AdminOfficer, RoleName::Hod, RoleName::Dean] as $role) {
            if ($this->hasRole($role->value)) {
                return $role;
            }
        }

        return null;
    }

    public function isReviewer(): bool
    {
        return $this->hasAnyRole([RoleName::Hod->value, RoleName::Dean->value]);
    }

    /**
     * The signature at the end of the staff member's correspondence
     * emails: the one they saved in their profile, or one generated from
     * their profile (name, designation, department, university).
     */
    public function emailSignature(): string
    {
        $saved = trim((string) $this->email_signature);

        if ($saved !== '') {
            return $saved;
        }

        $designation = match ($this->staffRole()) {
            RoleName::AdminOfficer => 'Admin Officer',
            RoleName::Hod => 'Head of Department',
            RoleName::Dean => 'Dean',
            default => null,
        };
        $unit = $this->staffRole() === RoleName::Dean ? $this->faculty?->name : $this->department?->name;

        return collect([$this->name, $designation, $unit, 'Superior University'])->filter()->implode('
');
    }

    /**
     * @return HasOne<Student, $this>
     */
    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    /**
     * A staff member's connected Gmail (for sending forwards).
     *
     * @return HasOne<GoogleAccount, $this>
     */
    public function googleAccount(): HasOne
    {
        return $this->hasOne(GoogleAccount::class);
    }

    /**
     * Connected and still usable Ã¢â‚¬â€ Google has not revoked or expired it.
     */
    public function hasConnectedGmail(): bool
    {
        return $this->googleAccount !== null && ! $this->googleAccount->needs_reconnect;
    }

    /**
     * 'invited' while an emailed link is still valid, 'expired' when it ran
     * out or was cancelled before being used, null for accounts that were
     * never invited or already accepted.
     */
    public function invitationStatus(): ?string
    {
        if ($this->invited_at === null || $this->invitation_accepted_at !== null) {
            return null;
        }

        return $this->invitation_token_hash !== null && $this->invitation_expires_at?->isFuture()
            ? 'invited'
            : 'expired';
    }

    /**
     * Queued, and never fails the registration or resend request: if the
     * email cannot be handed over, the failure is logged instead.
     */
    public function sendEmailVerificationNotification(): void
    {
        try {
            $this->notify(new QueuedVerifyEmail);
        } catch (Throwable $exception) {
            MailFailure::report('email verification', $exception);
        }
    }

    /**
     * Queued, and never fails the forgot-password request: if the email
     * cannot be handed over, the failure is logged instead.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        try {
            $this->notify(new QueuedResetPassword($token));
        } catch (Throwable $exception) {
            MailFailure::report('password reset', $exception);
        }
    }

    /**
     * @return HasMany<ApplicationMessage, $this>
     */
    public function sentMessages(): HasMany
    {
        return $this->hasMany(ApplicationMessage::class, 'sender_id');
    }

    /**
     * @return HasMany<ApplicationAttachment, $this>
     */
    public function uploadedAttachments(): HasMany
    {
        return $this->hasMany(ApplicationAttachment::class, 'uploaded_by');
    }

    /**
     * @return HasMany<InternalNote, $this>
     */
    public function internalNotes(): HasMany
    {
        return $this->hasMany(InternalNote::class, 'admin_id');
    }

    /**
     * @return HasMany<Announcement, $this>
     */
    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class, 'created_by');
    }

    /**
     * @return HasMany<ApplicationEvent, $this>
     */
    public function applicationEvents(): HasMany
    {
        return $this->hasMany(ApplicationEvent::class);
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * The URL of the profile photo, versioned so a new photo shows
     * immediately despite browser caching. Null when there is none.
     */
    public function avatarUrl(): ?string
    {
        if ($this->avatar_path === null) {
            return null;
        }

        return route('profile-photos.show', [
            'user' => $this,
            'v' => $this->avatar_updated_at->timestamp ?? 0,
        ]);
    }

    /**
     * Every Admin Officer in the given department Ã¢â‚¬â€ who to notify about
     * department-scoped application activity.
     *
     * @return EloquentCollection<int, User>
     */
    public static function adminOfficersInDepartment(int $departmentId): EloquentCollection
    {
        return User::query()
            ->where('department_id', $departmentId)
            ->role(RoleName::AdminOfficer->value)
            ->get();
    }

    /**
     * The one active HOD of a department, who receives its forwards.
     */
    public static function activeHodForDepartment(int $departmentId): ?self
    {
        return User::query()
            ->where('department_id', $departmentId)
            ->where('status', UserStatus::Active)
            ->role(RoleName::Hod->value)
            ->first();
    }

    /**
     * The one active Dean of a faculty, who receives its forwards.
     */
    public static function activeDeanForFaculty(?int $facultyId): ?self
    {
        if ($facultyId === null) {
            return null;
        }

        return User::query()
            ->where('faculty_id', $facultyId)
            ->where('status', UserStatus::Active)
            ->role(RoleName::Dean->value)
            ->first();
    }

    /**
     * Every active student in the given department Ã¢â‚¬â€ who to notify about
     * department-wide news such as a new timetable.
     *
     * @return EloquentCollection<int, User>
     */
    public static function activeStudentsInDepartment(int $departmentId): EloquentCollection
    {
        return User::query()
            ->where('department_id', $departmentId)
            ->where('status', UserStatus::Active)
            ->role(RoleName::Student->value)
            ->get();
    }
}
