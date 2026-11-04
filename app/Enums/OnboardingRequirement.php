<?php

namespace App\Enums;

enum OnboardingRequirement: string
{
    case IdCard = 'id_card';
    case ProfilePhoto = 'profile_photo';
    case Section = 'section';

    public function label(): string
    {
        return match ($this) {
            self::IdCard => __('ID card verified'),
            self::ProfilePhoto => __('Profile photo'),
            self::Section => __('Class section'),
        };
    }
}
