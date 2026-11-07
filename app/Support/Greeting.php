<?php

namespace App\Support;

use App\Enums\RoleName;
use App\Models\User;
use Carbon\CarbonInterface;

class Greeting
{
    /**
     * Words that mark a name as a job title rather than a personal name.
     */
    private const ROLE_WORDS = '/\b(admin|administrator|officer|head|department|hod|dean|super|registrar)\b/i';

    /**
     * Honorifics that are kept in front of the last name.
     */
    private const TITLES = '/^(dr|prof|engr|mr|ms|mrs|miss)\.?$/i';

    /**
     * Time-of-day greeting for the given moment (defaults to now in the app timezone).
     */
    public static function for(?CarbonInterface $moment = null): string
    {
        $hour = ($moment ?? now())->hour;

        return match (true) {
            $hour >= 5 && $hour < 12 => __('Good morning'),
            $hour >= 12 && $hour < 17 => __('Good afternoon'),
            $hour >= 17 && $hour < 21 => __('Good evening'),
            default => __('Hello'),
        };
    }

    /**
     * Greeting line for a staff member: "Good evening, Zeeshan", or the role
     * label ("Good evening, Admin Officer") when the name is not a personal one.
     */
    public static function forUser(User $user, ?CarbonInterface $moment = null): string
    {
        return __(':greeting, :name', [
            'greeting' => self::for($moment),
            'name' => self::displayName($user),
        ]);
    }

    /**
     * First name when the name looks personal; otherwise the role label.
     */
    public static function displayName(User $user): string
    {
        $greetAs = trim((string) $user->greet_as);

        if ($greetAs !== '') {
            return $greetAs;
        }

        $name = trim((string) $user->name);

        if ($name === '' || preg_match(self::ROLE_WORDS, $name) === 1) {
            return self::roleLabel($user);
        }

        $parts = preg_split('/\s+/', $name) ?: [$name];

        if (preg_match(self::TITLES, $parts[0]) === 1 && count($parts) > 1) {
            return $parts[0].' '.$parts[count($parts) - 1];
        }

        return $parts[0];
    }

    private static function roleLabel(User $user): string
    {
        foreach (RoleName::cases() as $role) {
            if ($user->hasRole($role->value)) {
                return __($role->label());
            }
        }

        return __('there');
    }
}
