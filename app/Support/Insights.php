<?php

namespace App\Support;

use App\Enums\RoleName;
use App\Models\Setting;
use App\Models\User;

/**
 * Which staff roles may see the Insights page. Each role has its own
 * switch in the settings table, off by default. The gate reads the
 * setting directly (never a cached copy of the result), so a change
 * applies on the next request.
 */
class Insights
{
    public const ADMIN_OFFICER_SETTING = 'insights.admin_officer';

    public const HOD_SETTING = 'insights.hod';

    public const DEAN_SETTING = 'insights.dean';

    /**
     * @return list<RoleName>
     */
    public static function roles(): array
    {
        return [RoleName::AdminOfficer, RoleName::Hod, RoleName::Dean];
    }

    public static function settingKey(RoleName $role): ?string
    {
        return match ($role) {
            RoleName::AdminOfficer => self::ADMIN_OFFICER_SETTING,
            RoleName::Hod => self::HOD_SETTING,
            RoleName::Dean => self::DEAN_SETTING,
            default => null,
        };
    }

    public static function isEnabledForRole(RoleName $role): bool
    {
        $key = self::settingKey($role);

        return $key !== null && Setting::get($key, '0') === '1';
    }

    public static function setEnabledForRole(RoleName $role, bool $enabled): void
    {
        $key = self::settingKey($role);

        if ($key !== null) {
            Setting::set($key, $enabled ? '1' : '0');
        }
    }

    /**
     * True when the user is an Admin Officer, HOD or Dean with a scope to
     * look at (a department, or a faculty for the Dean) whose role switch
     * is on.
     */
    public static function enabledFor(?User $user): bool
    {
        $role = $user?->staffRole();

        if ($role === null || ! in_array($role, self::roles(), true) || ! self::isEnabledForRole($role)) {
            return false;
        }

        return $role === RoleName::Dean ? $user->faculty_id !== null : $user->department_id !== null;
    }
}
