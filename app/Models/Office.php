<?php

namespace App\Models;

use App\Enums\RoleName;
use App\Models\Concerns\ScopedToAdminDepartment;
use Database\Factories\OfficeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A university office the Admin Officer forwards applications to by
 * email (Accounts, Exams, ...). Deleted only if never used in a forward,
 * otherwise only deactivated.
 *
 * @property int $department_id
 * @property string $name
 * @property string|null $code
 * @property bool $is_active
 * @property bool $available_to_hod
 * @property bool $available_to_dean
 */
class Office extends Model
{
    /** @use HasFactory<OfficeFactory> */
    use HasFactory, LogsActivity, ScopedToAdminDepartment;

    protected $fillable = [
        'department_id',
        'name',
        'code',
        'is_active',
        'available_to_hod',
        'available_to_dean',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'available_to_hod' => 'boolean',
            'available_to_dean' => 'boolean',
        ];
    }

    /**
     * The delete is logged by hand, so the package does not add a second entry.
     *
     * @var list<string>
     */
    protected static array $doNotRecordEvents = ['deleted'];

    /** Set by resolveUsage() so a list does not query per office and contact. */
    public ?bool $usageResolved = null;

    /**
     * Work out hasBeenUsed() for the offices of one department and all
     * their contacts (loaded as `contacts`) with a single query.
     *
     * @param  EloquentCollection<int, self>  $offices
     */
    public static function resolveUsage(EloquentCollection $offices): void
    {
        $contacts = $offices->flatMap(fn (self $office) => $office->contacts);

        $messages = $offices->isEmpty() ? collect() : CorrespondenceMessage::query()
            ->join('applications', 'applications.id', '=', 'correspondence_messages.application_id')
            ->where(function (Builder $query) use ($offices, $contacts) {
                $query->whereIn('correspondence_messages.office_contact_id', $contacts->pluck('id')->all())
                    ->orWhereIn('correspondence_messages.to_office_name', $offices->pluck('name')->all());
            })
            ->get(['correspondence_messages.office_contact_id', 'correspondence_messages.to_email', 'correspondence_messages.to_office_name', 'applications.department_id as application_department_id']);

        foreach ($offices as $office) {
            $anyContactUsed = false;

            foreach ($office->contacts as $contact) {
                $contact->setRelation('office', $office);
                $contact->usageResolved = $messages->contains(fn ($message) => $message->office_contact_id === $contact->id
                    || (mb_strtolower((string) $message->to_email) === mb_strtolower($contact->email) && mb_strtolower((string) $message->to_office_name) === mb_strtolower($office->name)));
                $anyContactUsed = $anyContactUsed || $contact->usageResolved;
            }

            $office->usageResolved = $anyContactUsed || $messages->contains(fn ($message) => mb_strtolower((string) $message->to_office_name) === mb_strtolower($office->name)
                && (int) $message->application_department_id === (int) $office->department_id);
        }
    }

    /**
     * Whether any forward went to this office or one of its contacts, by
     * link or by the saved copy of the office name in the same department.
     */
    public function hasBeenUsed(): bool
    {
        if ($this->usageResolved !== null) {
            return $this->usageResolved;
        }

        if ($this->contacts->contains(fn (OfficeContact $contact) => $contact->hasBeenUsed())) {
            return true;
        }

        return CorrespondenceMessage::query()
            ->where('to_office_name', $this->name)
            ->whereHas('application', fn (Builder $query) => $query->withoutGlobalScopes()->where('department_id', $this->department_id))
            ->exists();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['department_id', 'name', 'code', 'is_active', 'available_to_hod', 'available_to_dean'])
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
     * @return HasMany<OfficeContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(OfficeContact::class);
    }

    /**
     * Active offices of a department that this user may pick as a forward
     * recipient: the Admin Officer sees all of them, the HOD and Dean only
     * those switched on for them, anyone else none.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSelectableBy(Builder $query, User $user, int $departmentId): Builder
    {
        $query->withoutGlobalScopes()
            ->where('department_id', $departmentId)
            ->where('is_active', true);

        return match ($user->staffRole()) {
            RoleName::AdminOfficer => $query,
            RoleName::Hod => $query->where('available_to_hod', true),
            RoleName::Dean => $query->where('available_to_dean', true),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
