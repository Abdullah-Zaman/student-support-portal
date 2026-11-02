<?php

namespace App\Support;

use App\Models\Setting;

/**
 * How many days a finished application stays on the "Recently closed"
 * tab (staff) and dashboard section (students), from the settings table.
 */
class ClosedApplications
{
    public const STAFF_DAYS_SETTING = 'closed_visible_days_staff';

    public const STUDENT_DAYS_SETTING = 'closed_visible_days_student';

    public const DEFAULT_STAFF_DAYS = 10;

    public const DEFAULT_STUDENT_DAYS = 7;

    public static function staffDays(): int
    {
        return max(1, (int) Setting::get(self::STAFF_DAYS_SETTING, (string) self::DEFAULT_STAFF_DAYS));
    }

    public static function studentDays(): int
    {
        return max(1, (int) Setting::get(self::STUDENT_DAYS_SETTING, (string) self::DEFAULT_STUDENT_DAYS));
    }
}
