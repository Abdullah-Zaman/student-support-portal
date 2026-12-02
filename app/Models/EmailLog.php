<?php

namespace App\Models;

use App\Enums\EmailLogStatus;
use Database\Factories\EmailLogFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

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
