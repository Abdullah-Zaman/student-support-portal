<?php

namespace App\Enums;

enum VerificationStatus: string
{
    case Pending = 'pending';
    case Checking = 'checking';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case NeedsReview = 'needs_review';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Not verified yet'),
            self::Checking => __('Checking'),
            self::Approved => __('Verified'),
            self::Rejected => __('Rejected'),
            self::NeedsReview => __('Needs review'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'zinc',
            self::Checking => 'blue',
            self::Approved => 'green',
            self::Rejected => 'red',
            self::NeedsReview => 'amber',
        };
    }
}
