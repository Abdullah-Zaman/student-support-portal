<?php

namespace App\Models;

use App\Models\Concerns\ScopedToAdminDepartment;
use Database\Factories\CounselingScheduleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $department_id
 * @property string $teacher_name
 * @property int $day
 * @property string $starts_at
 * @property string $ends_at
 * @property string|null $location
 * @property int $created_by
 */
class CounselingSchedule extends Model
{
    /** @use HasFactory<CounselingScheduleFactory> */
    use HasFactory, ScopedToAdminDepartment;

    protected $fillable = [
        'department_id',
        'teacher_name',
        'day',
        'starts_at',
        'ends_at',
        'location',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'day' => 'integer',
        ];
    }

    public function dayName(): string
    {
        return TimetableClass::DAY_NAMES[$this->day] ?? '';
    }

    public function timeLabel(): string
    {
        return now()->setTimeFromTimeString($this->starts_at)->format('g:i A')
            .' – '.now()->setTimeFromTimeString($this->ends_at)->format('g:i A');
    }

    /**
     * @param  Builder<CounselingSchedule>  $query
     * @return Builder<CounselingSchedule>
     */
    public function scopeInOrder(Builder $query): Builder
    {
        return $query->orderBy('teacher_name')->orderBy('day')->orderBy('starts_at');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
