<?php

namespace App\Support;

use App\Enums\StudentEmailType;
use App\Models\Setting;
use App\Models\User;

/**
 * Whether an email to a student may be sent: the department's master
 * switch, the department's switch for that kind of email, and the
 * student's own "stop emails" flag. Bell notifications are never affected.
 * Everything is on until an Admin Officer switches it off.
 */
class StudentEmailSettings
{
    public static function masterEnabled(int $departmentId): bool
    {
        return Setting::get("student_emails.{$departmentId}.all", '1') === '1';
    }

    public static function setMaster(int $departmentId, bool $enabled): void
    {
        Setting::set("student_emails.{$departmentId}.all", $enabled ? '1' : '0');
    }

    public static function typeEnabled(int $departmentId, StudentEmailType $type): bool
    {
        return Setting::get("student_emails.{$departmentId}.type.{$type->value}", '1') === '1';
    }

    public static function setType(int $departmentId, StudentEmailType $type, bool $enabled): void
    {
        Setting::set("student_emails.{$departmentId}.type.{$type->value}", $enabled ? '1' : '0');
    }

    public static function allowsEmail(User $student, StudentEmailType $type): bool
    {
        $student->loadMissing('student');

        if ($student->student?->emails_stopped_at !== null) {
            return false;
        }

        if ($student->department_id === null) {
            return true;
        }

        return self::masterEnabled($student->department_id) && self::typeEnabled($student->department_id, $type);
    }
}
