<?php

namespace App\Enums;

use App\Support\StudentSemester;
use Carbon\CarbonImmutable;

/**
 * The period an Insights page covers, counted by submission date.
 */
enum InsightsRange: string
{
    case ThisSemester = 'semester';
    case Days30 = '30';
    case Days90 = '90';
    case Days365 = '365';
    case All = 'all';

    public function label(): string
    {
        return match ($this) {
            self::ThisSemester => 'This semester',
            self::Days30 => '30 days',
            self::Days90 => '90 days',
            self::Days365 => '365 days',
            self::All => 'All',
        };
    }

    /**
     * The first moment of the period, or null for all time.
     */
    public function start(?CarbonImmutable $now = null): ?CarbonImmutable
    {
        $now ??= CarbonImmutable::now();

        return match ($this) {
            self::ThisSemester => self::semesterStart($now),
            self::Days30 => $now->subDays(30)->startOfDay(),
            self::Days90 => $now->subDays(90)->startOfDay(),
            self::Days365 => $now->subDays(365)->startOfDay(),
            self::All => null,
        };
    }

    /**
     * The period of the same length just before this one, for the
     * "change vs last period" figures. Null for all time.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public function previous(?CarbonImmutable $now = null): ?array
    {
        $now ??= CarbonImmutable::now();
        $start = $this->start($now);

        if ($start === null) {
            return null;
        }

        return [$start->subSeconds((int) $start->diffInSeconds($now, true)), $start];
    }

    /**
     * The most recent Fall or Spring start date on or before today.
     */
    private static function semesterStart(CarbonImmutable $now): CarbonImmutable
    {
        $latest = $now->subYears(2);

        foreach ([$now->year, $now->year - 1] as $year) {
            foreach ([StudentSemester::fallStartMonth(), StudentSemester::springStartMonth()] as $month) {
                $start = $now->setDate($year, $month, 1)->startOfDay();

                if ($start->lessThanOrEqualTo($now) && $start->greaterThan($latest)) {
                    $latest = $start;
                }
            }
        }

        return $latest;
    }
}
