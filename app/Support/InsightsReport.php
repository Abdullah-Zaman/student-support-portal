<?php

namespace App\Support;

use App\Enums\ApplicationStatus;
use App\Enums\InsightsRange;
use App\Enums\RoleName;
use App\Models\Application;
use App\Models\Department;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Counts and averages for the Insights page, never a name or a row of
 * personal data. Submitted, resolved, rejected, category, program, batch,
 * resolution time and the weekly trend are added up from the daily
 * rollup table; what is still open (by status and by who holds it) is a
 * live query on open applications only. Results are cached for 30
 * seconds so repeated refreshes do not reach the database.
 */
class InsightsReport
{
    public const CACHE_SECONDS = 30;

    public const TREND_WEEKS = 12;

    /** Where a pending application sits, in the order they are shown. */
    public const STAGES = [
        'admin_officer' => 'Admin Officer',
        'hod' => 'HOD',
        'dean' => 'Dean',
        'registrar_offices' => 'Registrar and offices',
    ];

    /**
     * @param  list<int>  $departmentIds
     */
    public function __construct(
        public readonly array $departmentIds,
        public readonly string $scopeKey,
        public readonly string $scopeName,
        public readonly bool $isFaculty,
        public readonly InsightsRange $range,
    ) {}

    public static function forUser(User $user, InsightsRange $range): self
    {
        if ($user->staffRole() === RoleName::Dean) {
            return self::forFaculty((int) $user->faculty_id, $range);
        }

        return self::forDepartment((int) $user->department_id, $range);
    }

    public static function forDepartment(int $departmentId, InsightsRange $range): self
    {
        return new self([$departmentId], 'department.'.$departmentId, (string) Department::query()->whereKey($departmentId)->value('name'), false, $range);
    }

    public static function forFaculty(int $facultyId, InsightsRange $range): self
    {
        $ids = array_values(Department::query()->where('faculty_id', $facultyId)->pluck('id')->map(fn ($id): int => (int) $id)->all());
        $name = (string) DB::table('faculties')->where('id', $facultyId)->value('name');

        return new self($ids, 'faculty.'.$facultyId, $name, true, $range);
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return Cache::remember('insights.'.$this->scopeKey.'.'.$this->range->value, self::CACHE_SECONDS, fn (): array => $this->compute());
    }

    /**
     * The three numbers for the dashboard card, always for this semester.
     *
     * @return array{pending: int, average_seconds: int|null, this_week: int, generated_at: string}
     */
    public function dashboardCard(): array
    {
        return Cache::remember('insights.card.'.$this->scopeKey, self::CACHE_SECONDS, function (): array {
            $start = InsightsRange::ThisSemester->start();
            $summary = $this->summary($start);

            return [
                'pending' => $this->openRows($start)->where('status', '!=', ApplicationStatus::InfoRequired->value)->sum('total'),
                'average_seconds' => $summary['average_seconds'],
                'this_week' => (int) $this->rollup(CarbonImmutable::now()->startOfWeek())->sum('r.submitted'),
                'generated_at' => CarbonImmutable::now()->toIso8601String(),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function compute(): array
    {
        $now = CarbonImmutable::now();
        $start = $this->range->start($now);
        $previous = $this->range->previous($now);
        $open = $this->openRows($start);
        $summary = $this->summary($start);

        $waiting = (int) $open->where('status', ApplicationStatus::InfoRequired->value)->sum('total');
        $summary += ['pending' => (int) $open->where('status', '!=', ApplicationStatus::InfoRequired->value)->sum('total'), 'waiting' => $waiting];

        $report = [
            'generated_at' => $now->toIso8601String(),
            'scope' => $this->scopeName,
            'is_faculty' => $this->isFaculty,
            'summary' => $summary,
            'previous' => $previous ? $this->summary($previous[0], $previous[1]) : null,
            'by_status' => $this->byStatus($open, $summary),
            'by_category' => $this->byCategory($start),
            'pending_by_stage' => $this->pendingByStage($open, $waiting),
            'by_program' => $this->byProgram($start),
            'by_batch' => $this->byBatch($start),
            'weekly' => $this->weekly($now),
        ];

        if ($this->isFaculty) {
            $report['departments'] = $this->departments($start, $open);
            $report['department_stages'] = $this->departmentStages($open);
        }

        return $report;
    }

    private function rollup(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): Builder
    {
        return DB::table(ApplicationStatsRollup::TABLE.' as r')
            ->whereIn('r.department_id', $this->departmentIds)
            ->when($from, fn (Builder $query) => $query->where('r.date', '>=', $from->toDateString()))
            ->when($to, fn (Builder $query) => $query->where('r.date', '<', $to->toDateString()));
    }

    /**
     * @return array{submitted: int, resolved: int, rejected: int, average_seconds: int|null}
     */
    private function summary(?CarbonImmutable $from, ?CarbonImmutable $to = null): array
    {
        $row = $this->rollup($from, $to)
            ->selectRaw('COALESCE(SUM(r.submitted), 0) as submitted, COALESCE(SUM(r.resolved), 0) as resolved, COALESCE(SUM(r.rejected), 0) as rejected, COALESCE(SUM(r.resolution_seconds), 0) as seconds')
            ->first();

        return [
            'submitted' => (int) $row->submitted,
            'resolved' => (int) $row->resolved,
            'rejected' => (int) $row->rejected,
            'average_seconds' => (int) $row->resolved > 0 ? (int) round((int) $row->seconds / (int) $row->resolved) : null,
        ];
    }

    /**
     * Open applications grouped by department, status and who holds
     * them. Finished applications are never read here.
     *
     * @return Collection<int, stdClass>
     */
    private function openRows(?CarbonImmutable $from): Collection
    {
        return Application::query()
            ->withoutGlobalScopes()
            ->whereIn('applications.department_id', $this->departmentIds)
            ->whereNotIn('applications.status', self::finishedValues())
            ->when($from, fn ($query) => $query->where('applications.created_at', '>=', $from))
            ->selectRaw('applications.department_id as department_id, applications.status as status, '.self::stageExpression().' as stage, COUNT(*) as total')
            ->groupBy('applications.department_id', 'applications.status', DB::raw(self::stageExpression()))
            ->toBase()
            ->get();
    }

    /**
     * @return list<string>
     */
    private static function finishedValues(): array
    {
        return array_map(fn (ApplicationStatus $status): string => $status->value, ApplicationStatus::finished());
    }

    /**
     * @return literal-string
     */
    private static function stageExpression(): string
    {
        return "CASE WHEN applications.status = 'info_required' THEN 'waiting'"
            ." WHEN applications.forwarded_to IN ('registrar','office') THEN 'registrar_offices'"
            ." WHEN applications.forwarded_to IS NULL THEN 'admin_officer'"
            .' ELSE applications.forwarded_to END';
    }

    /**
     * @param  Collection<int, stdClass>  $open
     * @param  array<string, mixed>  $summary
     * @return list<array{key: string, label: string, count: int}>
     */
    private function byStatus(Collection $open, array $summary): array
    {
        $rows = [];

        foreach ([ApplicationStatus::Submitted, ApplicationStatus::UnderReview, ApplicationStatus::InfoRequired, ApplicationStatus::InProgress] as $status) {
            $rows[] = [
                'key' => $status->value,
                'label' => $status === ApplicationStatus::InfoRequired ? 'Waiting on student' : ucfirst(str_replace('_', ' ', $status->value)),
                'count' => (int) $open->where('status', $status->value)->sum('total'),
            ];
        }

        $rows[] = ['key' => 'resolved', 'label' => 'Resolved', 'count' => (int) $summary['resolved']];
        $rows[] = ['key' => 'rejected', 'label' => 'Rejected', 'count' => (int) $summary['rejected']];

        return $rows;
    }

    /**
     * @param  Collection<int, stdClass>  $open
     * @return array{stages: list<array{label: string, count: int}>, waiting: int}
     */
    private function pendingByStage(Collection $open, int $waiting): array
    {
        $stages = [];

        foreach (self::STAGES as $key => $label) {
            $stages[] = ['label' => $label, 'count' => (int) $open->where('stage', $key)->sum('total')];
        }

        return ['stages' => $stages, 'waiting' => $waiting];
    }

    /**
     * @return list<array{label: string, count: int}>
     */
    private function byCategory(?CarbonImmutable $from): array
    {
        return $this->labelled(
            $this->rollup($from)
                ->join('application_categories as c', 'c.id', '=', 'r.category_id')
                ->selectRaw('c.name as label, SUM(r.submitted) as total')
                ->groupBy('c.name')
                ->orderByDesc('total')
                ->orderBy('label')
                ->limit(10),
        );
    }

    /**
     * @return list<array{label: string, count: int}>
     */
    private function byProgram(?CarbonImmutable $from): array
    {
        return $this->labelled(
            $this->rollup($from)
                ->leftJoin('programs as p', 'p.id', '=', 'r.program_id')
                ->selectRaw('p.code as label, SUM(r.submitted) as total')
                ->groupBy('p.code')
                ->orderByDesc('total')
                ->orderBy('label'),
        );
    }

    /**
     * @return list<array{label: string, count: int}>
     */
    private function byBatch(?CarbonImmutable $from): array
    {
        return $this->labelled(
            $this->rollup($from)
                ->selectRaw('r.batch as label, SUM(r.submitted) as total')
                ->groupBy('r.batch')
                ->orderByDesc('total')
                ->orderBy('label')
                ->limit(8),
        );
    }

    /**
     * @return list<array{label: string, count: int}>
     */
    private function labelled(Builder $query): array
    {
        return array_values($query->get()
            ->map(fn (object $row): array => ['label' => (string) (($row->label ?? '') !== '' ? $row->label : '-'), 'count' => (int) $row->total])
            ->all());
    }

    /**
     * Submissions per week for the last twelve weeks, oldest first.
     *
     * @return list<array{label: string, count: int, current: bool}>
     */
    private function weekly(CarbonImmutable $now): array
    {
        $firstWeek = $now->startOfWeek()->subWeeks(self::TREND_WEEKS - 1);

        $perDay = $this->rollup($firstWeek)
            ->selectRaw('r.date as day, SUM(r.submitted) as total')
            ->groupBy('r.date')
            ->get()
            ->mapWithKeys(fn (object $row): array => [substr((string) $row->day, 0, 10) => (int) $row->total]);

        $weeks = [];

        for ($i = 0; $i < self::TREND_WEEKS; $i++) {
            $weekStart = $firstWeek->addWeeks($i);
            $count = 0;

            for ($day = 0; $day < 7; $day++) {
                $count += (int) ($perDay[$weekStart->addDays($day)->toDateString()] ?? 0);
            }

            $weeks[] = ['label' => $weekStart->format('j M'), 'count' => $count, 'current' => $i === self::TREND_WEEKS - 1];
        }

        return $weeks;
    }

    /**
     * One comparison row per department of the Dean's faculty.
     *
     * @param  Collection<int, stdClass>  $open
     * @return list<array{name: string, submitted: int, resolved: int, rejected: int, pending: int, waiting: int, average_seconds: int|null}>
     */
    private function departments(?CarbonImmutable $from, Collection $open): array
    {
        $stats = $this->rollup($from)
            ->selectRaw('r.department_id as department_id, SUM(r.submitted) as submitted, SUM(r.resolved) as resolved, SUM(r.rejected) as rejected, SUM(r.resolution_seconds) as seconds')
            ->groupBy('r.department_id')
            ->get()
            ->keyBy('department_id');

        return array_values(Department::query()
            ->whereIn('id', $this->departmentIds)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->map(function (string $name, int $id) use ($stats, $open): array {
                $row = $stats[$id] ?? null;
                $mine = $open->where('department_id', $id);
                $resolved = (int) ($row->resolved ?? 0);

                return [
                    'name' => $name,
                    'submitted' => (int) ($row->submitted ?? 0),
                    'resolved' => $resolved,
                    'rejected' => (int) ($row->rejected ?? 0),
                    'pending' => (int) $mine->where('status', '!=', ApplicationStatus::InfoRequired->value)->sum('total'),
                    'waiting' => (int) $mine->where('status', ApplicationStatus::InfoRequired->value)->sum('total'),
                    'average_seconds' => $resolved > 0 ? (int) round((int) $row->seconds / $resolved) : null,
                ];
            })
            ->all());
    }

    /**
     * Pending applications per department split by stage, for the
     * stacked bars. Waiting on the student is left out of the stages.
     *
     * @param  Collection<int, stdClass>  $open
     * @return list<array{name: string, stages: array<string, int>}>
     */
    private function departmentStages(Collection $open): array
    {
        return array_values(Department::query()
            ->whereIn('id', $this->departmentIds)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->map(function (string $name, int $id) use ($open): array {
                $stages = [];

                foreach (array_keys(self::STAGES) as $key) {
                    $stages[$key] = (int) $open->where('department_id', $id)->where('stage', $key)->sum('total');
                }

                return ['name' => $name, 'stages' => $stages];
            })
            ->all());
    }

    /**
     * @param  literal-string  $from
     * @param  literal-string  $to
     * @return literal-string
     */
    public static function secondsBetween(string $from, string $to): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "(strftime('%s', {$to}) - strftime('%s', {$from}))"
            : "TIMESTAMPDIFF(SECOND, {$from}, {$to})";
    }
}
