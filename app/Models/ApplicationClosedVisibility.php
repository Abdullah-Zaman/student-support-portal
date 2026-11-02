<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One staff member's own choice of how long a finished application stays
 * on their "Recently closed" tab. Never read for anyone but that user.
 *
 * @property Carbon $visible_until
 */
class ApplicationClosedVisibility extends Model
{
    protected $table = 'application_closed_visibility';

    protected $fillable = [
        'application_id',
        'user_id',
        'visible_until',
    ];

    protected function casts(): array
    {
        return [
            'visible_until' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
