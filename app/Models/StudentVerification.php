<?php

namespace App\Models;

use App\Enums\VerificationMethod;
use App\Enums\VerificationStatus;
use App\Notifications\StudentCardNeedsReview;
use Database\Factories\StudentVerificationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $student_id
 * @property string|null $card_path
 * @property VerificationStatus $status
 * @property string|null $extracted_name
 * @property string|null $extracted_registration_no
 * @property bool|null $name_matched
 * @property bool|null $roll_matched
 * @property int $attempts
 * @property string|null $rejection_reason
 * @property string|null $review_note
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property VerificationMethod|null $method
 */
class StudentVerification extends Model
{
    /** @use HasFactory<StudentVerificationFactory> */
    use HasFactory;

    /**
     * Mirrors the column defaults, so a freshly created row is usable
     * without reloading it.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'attempts' => 0,
    ];

    protected $fillable = [
        'student_id',
        'card_path',
        'status',
        'extracted_name',
        'extracted_registration_no',
        'name_matched',
        'roll_matched',
        'attempts',
        'rejection_reason',
        'review_note',
        'reviewed_by',
        'reviewed_at',
        'method',
    ];

    protected function casts(): array
    {
        return [
            'status' => VerificationStatus::class,
            'method' => VerificationMethod::class,
            'name_matched' => 'boolean',
            'roll_matched' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    public function isApproved(): bool
    {
        return $this->status === VerificationStatus::Approved;
    }

    public const MAX_ATTEMPTS = 3;

    /**
     * Whether the student may upload (another) card. Not once it is
     * approved, not while it waits for staff review (after the third failed
     * check), and not while a check is running unless it has been stuck for
     * several minutes (for example because no queue worker was running).
     * Staff rejecting a card resets the attempts.
     */
    public function acceptsUpload(): bool
    {
        return match ($this->status) {
            VerificationStatus::Approved, VerificationStatus::NeedsReview => false,
            VerificationStatus::Checking => $this->updated_at !== null && $this->updated_at->lt(now()->subMinutes(5)),
            default => $this->attempts < self::MAX_ATTEMPTS,
        };
    }

    public function attemptsLeft(): int
    {
        return max(0, self::MAX_ATTEMPTS - $this->attempts);
    }

    public function hasCardFile(): bool
    {
        return $this->card_path !== null && Storage::disk('local')->exists($this->card_path);
    }

    public function deleteCardFile(): void
    {
        if ($this->card_path !== null) {
            Storage::disk('local')->delete($this->card_path);
        }

        $this->card_path = null;
    }

    /**
     * Tells the Admin Officers of the student's department that this card
     * is waiting for a manual check.
     */
    public function notifyAdminOfficers(): void
    {
        $departmentId = $this->student->user->department_id;

        if ($departmentId !== null) {
            Notification::send(User::adminOfficersInDepartment($departmentId), new StudentCardNeedsReview($this));
        }
    }

    /**
     * Unscoped, so the card of a student in another department still
     * resolves and the policy can refuse it cleanly.
     *
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
