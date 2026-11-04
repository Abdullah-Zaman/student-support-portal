<?php

namespace App\Support;

use App\Enums\OnboardingRequirement;
use App\Enums\RoleName;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentVerification;
use App\Models\TimetableVersion;
use App\Models\User;

/**
 * What a new student must finish before using the portal, and which of
 * those requirements the Super Admin has switched on. Every switch is a
 * setting, so turning one off takes effect for everyone immediately.
 */
class OnboardingRequirements
{
    public const ENABLED_SETTING = 'onboarding.enabled';

    public const REQUIRE_ID_CARD_SETTING = 'onboarding.require_id_card';

    public const CHECK_NAME_SETTING = 'onboarding.check_name';

    public const CHECK_REGISTRATION_NO_SETTING = 'onboarding.check_registration_no';

    public const REQUIRE_PHOTO_SETTING = 'onboarding.require_photo';

    public const REQUIRE_SECTION_SETTING = 'onboarding.require_section';

    /**
     * Every toggle with its settings key, for the settings page and seeder.
     *
     * @return array<string, string>
     */
    public static function toggleKeys(): array
    {
        return [
            'enabled' => self::ENABLED_SETTING,
            'require_id_card' => self::REQUIRE_ID_CARD_SETTING,
            'check_name' => self::CHECK_NAME_SETTING,
            'check_registration_no' => self::CHECK_REGISTRATION_NO_SETTING,
            'require_photo' => self::REQUIRE_PHOTO_SETTING,
            'require_section' => self::REQUIRE_SECTION_SETTING,
        ];
    }

    public static function isEnabled(string $settingKey): bool
    {
        return Setting::get($settingKey, '1') !== '0';
    }

    public static function checksName(): bool
    {
        return self::isEnabled(self::CHECK_NAME_SETTING);
    }

    public static function checksRegistrationNo(): bool
    {
        return self::isEnabled(self::CHECK_REGISTRATION_NO_SETTING);
    }

    /**
     * Whether the requirement is switched on for everyone.
     */
    public static function isRequired(OnboardingRequirement $requirement): bool
    {
        return self::isEnabled(match ($requirement) {
            OnboardingRequirement::IdCard => self::REQUIRE_ID_CARD_SETTING,
            OnboardingRequirement::ProfilePhoto => self::REQUIRE_PHOTO_SETTING,
            OnboardingRequirement::Section => self::REQUIRE_SECTION_SETTING,
        });
    }

    /**
     * Whether the onboarding gate applies to this user at all: only
     * students who have not passed out, while the gate is on.
     */
    public static function appliesTo(User $user): bool
    {
        if (! self::isEnabled(self::ENABLED_SETTING) || ! $user->hasRole(RoleName::Student->value)) {
            return false;
        }

        $student = $user->student;

        return $student !== null && ! $student->is_alumni && ! $student->onboarding_exempt;
    }

    /**
     * Requirements the student still has to meet, in the order they are
     * shown. Empty when the gate does not apply or everything is done.
     *
     * @return list<OnboardingRequirement>
     */
    public static function pendingFor(User $user): array
    {
        if (! self::appliesTo($user)) {
            return [];
        }

        $pending = [];

        foreach (OnboardingRequirement::cases() as $requirement) {
            if (self::isRequired($requirement) && ! self::isSatisfied($user, $requirement)) {
                $pending[] = $requirement;
            }
        }

        return $pending;
    }

    public static function isSatisfied(User $user, OnboardingRequirement $requirement): bool
    {
        if ($user->student?->isOnboardingWaived($requirement)) {
            return true;
        }

        return match ($requirement) {
            OnboardingRequirement::IdCard => self::verificationOf($user->student)?->isApproved() ?? false,
            OnboardingRequirement::ProfilePhoto => $user->avatar_path !== null,
            OnboardingRequirement::Section => self::hasSection($user),
        };
    }

    /**
     * Sections the student can pick for their semester from the published
     * timetable. Empty when no timetable is published or it has none for
     * their semester, in which case there is nothing to choose.
     *
     * @return list<string>
     */
    public static function sectionOptions(User $user): array
    {
        $student = $user->student;

        return TimetableVersion::publishedForDepartment($user->department_id)
            ?->sectionNames($student->program->code, $student->current_semester) ?? [];
    }

    private static function hasSection(User $user): bool
    {
        $options = self::sectionOptions($user);

        return $options === [] || in_array($user->student->section, $options, true);
    }

    private static function verificationOf(?Student $student): ?StudentVerification
    {
        return $student === null ? null : StudentVerification::query()->where('student_id', $student->id)->first();
    }
}
