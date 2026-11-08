<?php

namespace App\Support;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Daily counters behind Insights: one row per submission date,
 * department, program, batch and category. Kept up to date when an
 * application is created, changes status or is deleted, and rebuilt from
 * the real applications every night (and by hand) to repair any drift.
 *
 * @phpstan-type Counts array{submitted: int, resolved: int, rejected: int, resolution_seconds: int}
 */
class ApplicationStatsRollup
{
    public const TABLE = 'application_daily_stats';

    /** Attributes whose change moves an application between rollup rows or counters. */
    public const WATCHED = ['created_at', 'status', 'finished_at', 'department_id', 'category_id', 'student_id'];

    /**
     * The row key and counters an application contributes, from its
     * current or its original (before the save) attributes.
     *
     * @return array{key: array<string, mixed>, counts: Counts}
     */
    public static function contribution(Application $application, bool $original = false): array
    {
        $value = fn (string $attribute): mixed => $original ? $application->getRawOriginal($attribute) : ($application->getAttributes()[$attribute] ?? null);

        $student = DB::table('students')->where('id', $value('student_id'))->first(['program_id', 'batch']);
        $status = $value('status');
        $status = $status instanceof ApplicationStatus ? $status->value : (string) $status;
        $createdAt = CarbonImmutable::parse((string) $value('created_at'));
        $finishedAt = $value('finished_at');
        $resolved = in_array($status, ['resolved', 'closed'], true);

        return [
            'key' => [
                'date' => $createdAt->toDateString(),
                'department_id' => (int) $value('department_id'),
                'program_id' => (int) ($student->program_id ?? 0),
                'batch' => (string) ($student->batch ?? ''),
                'category_id' => (int) $value('category_id'),
            ],
            'counts' => [
                'submitted' => 1,
                'resolved' => $resolved ? 1 : 0,
                'rejected' => $status === 'rejected' ? 1 : 0,
                'resolution_seconds' => $resolved && $finishedAt !== null ? max(0, (int) $createdAt->diffInSeconds(CarbonImmutable::parse((string) $finishedAt), true)) : 0,
            ],
        ];
    }

    public static function applicationCreated(Application $application): void
    {
        self::add(self::contribution($application), 1);
    }

    public static function applicationUpdated(Application $application): void
    {
        if (! $application->wasChanged(self::WATCHED)) {
            return;
        }

        DB::transaction(function () use ($application) {
            self::add(self::contribution($application, original: true), -1);
            self::add(self::contribution($application), 1);
        });
    }

    public static function applicationDeleted(Application $application): void
    {
        self::add(self::contribution($application), -1);
    }

    /**
     * @param  array{key: array<string, mixed>, counts: Counts}  $contribution
     */
    private static function add(array $contribution, int $sign): void
    {
        DB::transaction(function () use ($contribution, $sign) {
            DB::table(self::TABLE)->insertOrIgnore($contribution['key'] + ['submitted' => 0, 'resolved' => 0, 'rejected' => 0, 'resolution_seconds' => 0]);

            DB::table(self::TABLE)->where($contribution['key'])->incrementEach(
                array_map(fn (int $count): int => $count * $sign, $contribution['counts']),
            );
        });
    }

    /**
     * Recompute every row from the real applications and replace the
     * table if anything differs. Returns how many rows were wrong
     * (missing, extra or with different numbers) and logs them.
     */
    public static function rebuild(): int
    {
        $seconds = InsightsReport::secondsBetween('a.created_at', 'a.finished_at');

        $real = DB::table('applications as a')
            ->leftJoin('students as s', 's.id', '=', 'a.student_id')
            ->selectRaw('DATE(a.created_at) as date, a.department_id as department_id, COALESCE(s.program_id, 0) as program_id, COALESCE(s.batch, \'\') as batch, a.category_id as category_id')
            ->selectRaw('COUNT(*) as submitted')
            ->selectRaw("COALESCE(SUM(CASE WHEN a.status IN ('resolved','closed') THEN 1 ELSE 0 END), 0) as resolved")
            ->selectRaw("COALESCE(SUM(CASE WHEN a.status = 'rejected' THEN 1 ELSE 0 END), 0) as rejected")
            ->selectRaw("COALESCE(SUM(CASE WHEN a.status IN ('resolved','closed') AND a.finished_at IS NOT NULL THEN {$seconds} ELSE 0 END), 0) as resolution_seconds")
            ->groupByRaw('DATE(a.created_at), a.department_id, COALESCE(s.program_id, 0), COALESCE(s.batch, \'\'), a.category_id')
            ->get()
            ->map(fn (object $row): array => [
                'date' => (string) $row->date,
                'department_id' => (int) $row->department_id,
                'program_id' => (int) $row->program_id,
                'batch' => (string) $row->batch,
                'category_id' => (int) $row->category_id,
                'submitted' => (int) $row->submitted,
                'resolved' => (int) $row->resolved,
                'rejected' => (int) $row->rejected,
                'resolution_seconds' => (int) $row->resolution_seconds,
            ]);

        $signature = fn (array $row): string => implode('|', [$row['date'], $row['department_id'], $row['program_id'], $row['batch'], $row['category_id']]);
        $numbers = fn (array $row): string => implode('|', [$row['submitted'], $row['resolved'], $row['rejected'], $row['resolution_seconds']]);

        $stored = DB::table(self::TABLE)->get()->map(fn (object $row): array => [
            'date' => substr((string) $row->date, 0, 10),
            'department_id' => (int) $row->department_id,
            'program_id' => (int) $row->program_id,
            'batch' => (string) $row->batch,
            'category_id' => (int) $row->category_id,
            'submitted' => (int) $row->submitted,
            'resolved' => (int) $row->resolved,
            'rejected' => (int) $row->rejected,
            'resolution_seconds' => (int) $row->resolution_seconds,
        ])->keyBy($signature);

        $realByKey = $real->keyBy($signature);
        $wrong = $realByKey->filter(fn (array $row, string $key): bool => ! isset($stored[$key]) || $numbers($stored[$key]) !== $numbers($row))->count()
            + $stored->keys()->diff($realByKey->keys())->count();

        if ($wrong > 0) {
            DB::transaction(function () use ($real) {
                DB::table(self::TABLE)->delete();

                foreach ($real->chunk(500) as $chunk) {
                    DB::table(self::TABLE)->insert($chunk->values()->all());
                }
            });

            Log::warning('Insights rollup rebuilt: '.$wrong.' row(s) differed from the real applications and were fixed.');
        }

        return $wrong;
    }
}
