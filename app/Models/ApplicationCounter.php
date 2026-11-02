<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ApplicationCounter extends Model
{
    protected $fillable = [
        'department_id',
        'year',
        'last_number',
    ];

    /**
     * Take the next application number of a department for a year. Must run
     * inside a transaction: the counter row is locked until it commits, so
     * concurrent submissions can never receive the same number.
     *
     * @throws ValidationException when the department has no code
     */
    public static function nextApplicationNumber(int $departmentId, int $year): string
    {
        $code = strtoupper(trim((string) Department::query()->whereKey($departmentId)->value('code')));

        if ($code === '') {
            throw ValidationException::withMessages([
                'category_id' => __('This department has no code set, so the application cannot be submitted. Please contact the Super Admin.'),
            ]);
        }

        static::query()->insertOrIgnore([
            'department_id' => $departmentId,
            'year' => $year,
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $counter = static::query()
            ->where('department_id', $departmentId)
            ->where('year', $year)
            ->lockForUpdate()
            ->firstOrFail();

        $counter->increment('last_number');

        return sprintf('%s-%d-%06d', $code, $year, $counter->last_number);
    }
}
