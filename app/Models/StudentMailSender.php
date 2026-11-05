<?php

namespace App\Models;

use Database\Factories\StudentMailSenderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A Gmail account a department sends its student emails from (gmail.send
 * scope only). Tokens are encrypted at rest. Each account has a daily
 * limit and a count of what it has sent today, so the pool can rotate
 * between accounts and switch before one hits its limit.
 *
 * @property int $id
 * @property int $department_id
 * @property int|null $created_by
 * @property string $google_email
 * @property string|null $access_token
 * @property string $refresh_token
 * @property Carbon|null $token_expires_at
 * @property string|null $scopes
 * @property bool $needs_reconnect
 * @property bool $is_active
 * @property int $daily_limit
 * @property int $sent_today
 * @property Carbon|null $sent_on
 * @property Carbon $connected_at
 */
class StudentMailSender extends Model
{
    /** @use HasFactory<StudentMailSenderFactory> */
    use HasFactory;

    public const DEFAULT_DAILY_LIMIT = 400;

    protected $fillable = [
        'department_id',
        'created_by',
        'google_email',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'scopes',
        'needs_reconnect',
        'is_active',
        'daily_limit',
        'sent_today',
        'sent_on',
        'connected_at',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'needs_reconnect' => 'boolean',
            'is_active' => 'boolean',
            'daily_limit' => 'integer',
            'sent_today' => 'integer',
            'sent_on' => 'date',
            'connected_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * What this account has sent today; the stored count belongs to the
     * day it was last used and counts for nothing on a later day.
     */
    public function sentTodayCount(): int
    {
        return $this->sent_on !== null && $this->sent_on->isSameDay(now()) ? $this->sent_today : 0;
    }

    public function remainingToday(): int
    {
        return max(0, $this->daily_limit - $this->sentTodayCount());
    }

    /**
     * Switched on and still connected to Google (the daily limit is a
     * separate question).
     */
    public function isUsable(): bool
    {
        return $this->is_active && ! $this->needs_reconnect;
    }

    /**
     * Whether the stored access token can still be used for a minute.
     */
    public function hasFreshAccessToken(): bool
    {
        return $this->access_token !== null
            && $this->token_expires_at !== null
            && $this->token_expires_at->isAfter(now()->addMinute());
    }
}
