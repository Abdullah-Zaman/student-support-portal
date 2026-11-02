<?php

namespace App\Support;

use App\Models\Setting;

/**
 * How many days after an application is resolved or closed its student
 * may reopen it, from the settings table.
 */
class StudentReopen
{
    public const DAYS_SETTING = 'student_reopen_days';

    public const DEFAULT_DAYS = 7;

    public static function days(): int
    {
        return max(1, (int) Setting::get(self::DAYS_SETTING, (string) self::DEFAULT_DAYS));
    }
}
