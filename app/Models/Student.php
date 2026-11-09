<?php

namespace App\Models;

use App\Enums\OnboardingRequirement;
use App\Models\Concerns\HasUlid;
use App\Models\Concerns\ScopedToAdminDepartmentViaUser;
use App\Models\Scopes\AdminDepartmentScope;
use App\Support\StudentSemester;
use Database\Factories\StudentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $ulid
 * @property int|null $current_semester Computed from the batch, today's date and the staff offset.
 * @property int $semester_offset
 * @property string|null $semester_override_reason
 * @property bool $is_alumni
 * @property string|null $section
 * @property bool $onboarding_exempt
 * @property list<string>|null $onboarding_satisfied
 * @property string|null $onboarding_override_reason
 * @property Carbon|null $emails_stopped_at
 */
class Student extends Model
{
    /** @use HasFactory<StudentFactory> */
    use HasFactory, HasUlid, LogsActivity, ScopedToAdminDepartmentViaUser;

    protected $fillable = [
        'user_id',
        'registration_no',
        'program_id',
        'current_semester',
        'semester_offset',
        'semester_override_reason',
        'batch',
        'is_alumni',
        'section',
        'onboarding_exempt',
        'onboarding_satisfied',
        'onboarding_override_reason',
        'emails_stopped_at',
    ];

    /**
     * A semester assigned before the batch was known, applied on save.
     */
    private ?int $pendingSemester = null;

    protected function casts(): array
    {
        return [
            'is_alumni' => 'boolean',
            'semester_offset' => 'integer',
            'onboarding_exempt' => 'boolean',
            'onboarding_satisfied' => 'array',
            'emails_stopped_at' => 'datetime',
        ];
    }

    /**
     * Whether staff have waived the requirement for this student, either
     * by exempting them from onboarding or by marking it satisfied.
     */
    public function isOnboardingWaived(OnboardingRequirement $requirement): bool
    {
        return $this->onboarding_exempt || in_array($requirement->value, $this->onboarding_satisfied ?? [], true);
    }

    protected static function booted(): void
    {
        static::saving(function (Student $student): void {
            $student->attributes['registration_no_normalized'] = static::normalizeRegistrationNo((string) ($student->attributes['registration_no'] ?? ''));

            if ($student->pendingSemester !== null) {
                $student->attributes['semester_offset'] = $student->pendingSemester
                    - (StudentSemester::automatic((string) $student->batch) ?? 1);
                $student->pendingSemester = null;
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['registration_no', 'program_id', 'semester_offset', 'semester_override_reason', 'batch', 'is_alumni', 'section', 'onboarding_exempt', 'onboarding_satisfied', 'onboarding_override_reason', 'emails_stopped_at'])
            ->logOnlyDirty();
    }

    /**
     * The semester the student is in: the automatic semester from the
     * batch plus the staff offset, never above the programme's last
     * semester. Null for alumni and for an unreadable batch. Assigning a
     * value stores the offset that produces it.
     *
     * @return Attribute<int|null, int|null>
     */
    protected function currentSemester(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => $this->uncappedSemester() === null
                ? null
                : min(StudentSemester::totalSemesters(), $this->uncappedSemester()),
            set: function (?int $value): array {
                if ($value === null) {
                    return [];
                }

                if (! array_key_exists('batch', $this->attributes)) {
                    $this->pendingSemester = $value;

                    return [];
                }

                return ['semester_offset' => $value - (StudentSemester::automatic((string) $this->attributes['batch']) ?? 1)];
            },
        );
    }

    /**
     * The semester before it is capped at the programme's last one.
     */
    public function uncappedSemester(): ?int
    {
        if ($this->is_alumni) {
            return null;
        }

        $automatic = StudentSemester::automatic((string) $this->batch);

        return $automatic === null ? null : max(1, $automatic + (int) $this->semester_offset);
    }

    /**
     * Whether the student is past the length of the programme, which
     * staff should check (graduated, frozen, or a wrong override).
     */
    public function isBeyondNormalDuration(): bool
    {
        return ($this->uncappedSemester() ?? 0) > StudentSemester::totalSemesters();
    }

    /**
     * Partial registration number match that ignores case, spaces, dashes
     * and any other punctuation, so "F22 171" finds SU92-BSSEM-F22-171.
     *
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    public function scopeWhereRegistrationNoMatches(Builder $query, string $term, string $boolean = 'and'): Builder
    {
        $needle = static::normalizeRegistrationNo($term);

        if ($needle === '') {
            return $query->whereRaw('1 = 0', [], $boolean);
        }

        return $query->where('students.registration_no_normalized', 'like', '%'.$needle.'%', $boolean);
    }

    /**
     * Lowercase with every character except letters and digits removed.
     */
    public static function normalizeRegistrationNo(string $registrationNo): string
    {
        return strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', $registrationNo));
    }

    /**
     * Students currently in the given (capped) semester. The semester
     * depends on the batch, so the match is built per batch.
     *
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    public function scopeInSemester(Builder $query, int $semester): Builder
    {
        $total = StudentSemester::totalSemesters();
        $batches = static::withoutGlobalScopes()->where('is_alumni', false)->distinct()->pluck('batch');

        return $query->where('is_alumni', false)->where(function (Builder $query) use ($batches, $semester, $total): void {
            $query->whereRaw('1 = 0');

            foreach ($batches as $batch) {
                $automatic = StudentSemester::automatic((string) $batch);

                if ($automatic === null) {
                    continue;
                }

                $query->orWhere(function (Builder $query) use ($batch, $automatic, $semester, $total): void {
                    $query->where('batch', $batch);

                    match (true) {
                        $semester >= $total => $query->where('semester_offset', '>=', $total - $automatic),
                        $semester <= 1 => $query->where('semester_offset', '<=', 1 - $automatic),
                        default => $query->where('semester_offset', $semester - $automatic),
                    };
                });
            }
        });
    }

    /**
     * The current semester as a label: the number, or "Alumni" for a
     * passed-out student, who has none.
     */
    public function semesterLabel(): string
    {
        return $this->current_semester !== null ? (string) $this->current_semester : __('Alumni');
    }

    /**
     * The stored batch code (e.g. "F22") as a readable label (e.g. "Fall 2022").
     *
     * @return Attribute<string, never>
     */
    protected function batchLabel(): Attribute
    {
        return Attribute::make(
            get: fn () => self::labelForBatch((string) $this->batch),
        );
    }

    /**
     * "F22" becomes "Fall 2022", "S23" becomes "Spring 2023". Anything
     * else is returned unchanged.
     */
    public static function labelForBatch(string $batch): string
    {
        if (! preg_match('/^([FS])(\d{2})$/', $batch, $matches)) {
            return $batch;
        }

        $term = $matches[1] === 'F' ? 'Fall' : 'Spring';

        return "{$term} 20{$matches[2]}";
    }

    /**
     * Unscoped: anyone allowed to see the student may see their program,
     * even if a Super Admin has since moved it to another department.
     *
     * @return BelongsTo<Program, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class)->withoutGlobalScope(AdminDepartmentScope::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasOne<StudentVerification, $this>
     */
    public function verification(): HasOne
    {
        return $this->hasOne(StudentVerification::class);
    }

    /**
     * @return HasMany<Application, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }
}
