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
     * Seconds as "3.2 days", "5 hours" or "40 min"; a dash when there is
     * nothing to average.
     */
    public static function formatDuration(?int $seconds): string
    {
        if ($seconds === null) {
            return '-';
        }

        return match (true) {
            $seconds >= 86400 => rtrim(rtrim(number_format($seconds / 86400, 1), '0'), '.').' '.__('days'),
            $seconds >= 3600 => (int) round($seconds / 3600).' '.__('hours'),
            default => max(1, (int) round($seconds / 60)).' '.__('min'),
        };
    }

    /**
     * Whole-number percentage change from the previous figure, or null
     * when there is nothing to compare with.
     */
    public static function percentChange(int $current, ?int $previous): ?int
    {
        if ($previous === null || $previous === 0) {
            return null;
        }

        return (int) round(($current - $previous) / $previous * 100);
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
