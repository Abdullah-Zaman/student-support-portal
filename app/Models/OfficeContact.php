<?php

namespace App\Models;

use Database\Factories\OfficeContactFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One email recipient inside an office. Deleted only if never used in a
 * forward, otherwise only deactivated.
 *
 * @property int $office_id
 * @property string $name
 * @property string|null $designation
 * @property string $email
 * @property bool $is_active
 */
class OfficeContact extends Model
{
    /** Seeded demo contacts carry this in their designation and never receive mail. */
    public const DEMO_MARKER = '[demo]';

    /** @use HasFactory<OfficeContactFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = [
        'office_id',
        'name',
        'designation',
        'email',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * The delete is logged by hand with the name and email, so the package
     * does not add a second entry.
     *
     * @var list<string>
     */
    protected static array $doNotRecordEvents = ['deleted'];

    /** Set by Office::resolveUsage() so a list does not query per contact. */
    public ?bool $usageResolved = null;

    /**
     * Whether any forward went to this contact, by link or by the saved
     * copy of the recipient's email and office.
     */
    public function hasBeenUsed(): bool
    {
        if ($this->usageResolved !== null) {
            return $this->usageResolved;
        }

        return CorrespondenceMessage::query()
            ->where(function (Builder $query) {
                $query->where('office_contact_id', $this->id)
                    ->orWhere(function (Builder $query) {
                        $query->where('to_email', $this->email)
                            ->where('to_office_name', $this->loadMissing('office')->office->name);
                    });
            })
            ->exists();
    }

    public function isDemo(): bool
    {
        return str_contains((string) $this->designation, self::DEMO_MARKER);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['office_id', 'name', 'designation', 'email', 'is_active'])
            ->logOnlyDirty();
    }

    /**
     * @return BelongsTo<Office, $this>
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class)->withoutGlobalScopes();
    }
}
