<?php

namespace App\Enums;

enum VerificationMethod: string
{
    case Automatic = 'automatic';
    case Manual = 'manual';
    case ManualWithoutCard = 'manual_without_card';

    public function label(): string
    {
        return match ($this) {
            self::Automatic => __('Automatic'),
            self::Manual => __('Approved by staff'),
            self::ManualWithoutCard => __('Verified by staff without a card'),
        };
    }
}
