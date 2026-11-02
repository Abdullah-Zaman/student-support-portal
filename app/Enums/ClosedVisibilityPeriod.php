<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

/**
 * How long a staff member keeps a finished application on their
 * "Recently closed" tab, counted from the moment they choose it.
 */
enum ClosedVisibilityPeriod: string
{
    case Days5 = 'days_5';
    case Days10 = 'days_10';
    case Month1 = 'month_1';
    case Months2 = 'months_2';
    case Default = 'default';

    public function label(): string
    {
        return match ($this) {
            self::Days5 => __('5 days'),
            self::Days10 => __('10 days'),
            self::Month1 => __('1 month'),
            self::Months2 => __('2 months'),
            self::Default => __('Default'),
        };
    }

    /**
     * The date the application stays visible until, or null for Default
     * (the person's own choice is removed and the setting applies again).
     */
    public function visibleUntil(): ?CarbonImmutable
    {
        return match ($this) {
            self::Days5 => now()->toImmutable()->addDays(5),
            self::Days10 => now()->toImmutable()->addDays(10),
            self::Month1 => now()->toImmutable()->addMonthNoOverflow(),
            self::Months2 => now()->toImmutable()->addMonthsNoOverflow(2),
            self::Default => null,
        };
    }
}
