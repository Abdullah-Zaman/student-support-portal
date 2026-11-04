<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonInterface;

/**
 * Works out a student's semester from the batch in their registration
 * number and today's date. Only Fall and Spring terms exist: the intake
 * term is semester 1 and every later term adds 1. The months in which
 * each term starts come from the settings table.
 */
class StudentSemester
{
    public const FALL_START_SETTING = 'semester.fall_start_month';

    public const SPRING_START_SETTING = 'semester.spring_start_month';

    public const DEFAULT_FALL_START_MONTH = 8;

    public const DEFAULT_SPRING_START_MONTH = 2;

    public const DEFAULT_TOTAL_SEMESTERS = 8;

    public static function fallStartMonth(): int
    {
        return self::month(Setting::get(self::FALL_START_SETTING), self::DEFAULT_FALL_START_MONTH);
    }

    public static function springStartMonth(): int
    {
        return self::month(Setting::get(self::SPRING_START_SETTING), self::DEFAULT_SPRING_START_MONTH);
    }

    /**
     * Semesters in a full programme. The programs table has no such
     * column, so every programme currently counts as a BS degree.
     */
    public static function totalSemesters(): int
    {
        return self::DEFAULT_TOTAL_SEMESTERS;
    }

    /**
     * Position of the term running on the given date, counting Spring Y
     * as 2Y and Fall Y as 2Y + 1.
     */
    public static function currentTermOrdinal(?CarbonInterface $on = null): int
    {
        $on ??= now();
        $month = $on->month;
        $fallStart = self::fallStartMonth();
        $springStart = self::springStartMonth();

        $inFall = $fallStart < $springStart
            ? $month >= $fallStart && $month < $springStart
            : $month >= $fallStart || $month < $springStart;

        if ($inFall) {
            $year = ($fallStart > $springStart && $month < $fallStart) ? $on->year - 1 : $on->year;

            return 2 * $year + 1;
        }

        $year = ($springStart > $fallStart && $month < $springStart) ? $on->year - 1 : $on->year;

        return 2 * $year;
    }

    /**
     * Term position of a batch code: "F22" is Fall 2022, "S23" Spring 2023.
     */
    public static function batchTermOrdinal(string $batch): ?int
    {
        if (! preg_match('/^([FS])(\d{2})$/', strtoupper(trim($batch)), $matches)) {
            return null;
        }

        $year = 2000 + (int) $matches[2];

        return $matches[1] === 'F' ? 2 * $year + 1 : 2 * $year;
    }

    /**
     * The semester the batch is in on the given date before any override
     * or cap, or null when the batch code is not valid. Never below 1.
     */
    public static function automatic(string $batch, ?CarbonInterface $on = null): ?int
    {
        $batchOrdinal = self::batchTermOrdinal($batch);

        if ($batchOrdinal === null) {
            return null;
        }

        return max(1, self::currentTermOrdinal($on) - $batchOrdinal + 1);
    }

    /**
     * Whether the batch's intake term has not started yet.
     */
    public static function isFutureBatch(string $batch, ?CarbonInterface $on = null): bool
    {
        $batchOrdinal = self::batchTermOrdinal($batch);

        return $batchOrdinal !== null && $batchOrdinal > self::currentTermOrdinal($on);
    }

    private static function month(?string $value, int $default): int
    {
        $month = (int) $value;

        return $month >= 1 && $month <= 12 ? $month : $default;
    }
}
