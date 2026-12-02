<?php

namespace App\Models;

use App\Enums\EmailLogStatus;
use App\Enums\RoleName;
use Database\Factories\EmailLogFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One email the portal sent (or tried to send) and what became of it.
 *
 * @property string $id
 * @property int|null $user_id
 * @property int|null $application_id
 * @property string $recipient_email
 * @property string $subject
 * @property EmailLogStatus $status
 * @property string|null $failure_reason
 * @property Carbon|null $sent_at
 * @property Carbon|null $hidden_at
 * @property string|null $job_uuid
 * @property int $attempts
 */
class EmailLog extends Model
{
    /** @use HasFactory<EmailLogFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id',
        'application_id',
        'recipient_email',
        'subject',
        'status',
        'failure_reason',
        'sent_at',
        'hidden_at',
        'job_uuid',
        'attempts',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EmailLogStatus::class,
            'sent_at' => 'datetime',
            'hidden_at' => 'datetime',
        ];
    }

    /**
     * What a viewer may see: the Super Admin every row; an Admin Officer
     * the emails of students currently in their department, minus rows
     * hidden after the retention period.
     *
     * @param  Builder<EmailLog>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        if ($viewer->hasRole(RoleName::SuperAdmin->value)) {
            return;
        }

        $query->whereNull('hidden_at')
            ->whereHas('user', fn (Builder $user) => $user->where('department_id', $viewer->department_id));
    }

    /**
     * The status the email was about, taken from its subject
     * ("Application SE-2026-000007 — Under Review" gives "Under Review"),
     * or the whole subject when it has no such part.
     */
    public function emailedStatus(): string
    {
        return Str::contains($this->subject, ' — ') ? Str::afterLast($this->subject, ' — ') : $this->subject;
    }

    /**
     * Sent after at least one failed attempt.
     */
    public function wasRetried(): bool
    {
        return $this->status === EmailLogStatus::Sent && $this->attempts > 1;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
