<?php

namespace App\Models;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\Concerns\HasUlid;
use Database\Factories\SystemAlertFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One thing the Super Admin should know about. Repeats of the same problem
 * share a fingerprint and raise `occurrences` instead of adding rows. The
 * summary is sanitized before it is stored: no student data, passwords,
 * tokens or addresses.
 *
 * @property int $id
 * @property string $ulid
 * @property AlertType $type
 * @property string $fingerprint
 * @property AlertSeverity $severity
 * @property string $summary
 * @property int $occurrences
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property Carbon|null $last_emailed_at
 * @property Carbon|null $resolved_at
 * @property string|null $resolution
 */
class SystemAlert extends Model
{
    /** @use HasFactory<SystemAlertFactory> */
    use HasFactory, HasUlid;

    protected $fillable = [
        'type',
        'fingerprint',
        'severity',
        'summary',
        'occurrences',
        'first_seen_at',
        'last_seen_at',
        'last_emailed_at',
        'resolved_at',
        'resolution',
    ];

    protected function casts(): array
    {
        return [
            'type' => AlertType::class,
            'severity' => AlertSeverity::class,
            'occurrences' => 'integer',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'last_emailed_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<SystemAlert>  $query
     * @return Builder<SystemAlert>
     */
    public function scopeUnresolved(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    public function isCritical(): bool
    {
        return $this->severity === AlertSeverity::Critical;
    }
}
