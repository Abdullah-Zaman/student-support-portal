<?php

namespace App\Support;

use App\Enums\ApplicationStatus;
use App\Enums\InsightsRange;
use App\Enums\RoleName;
use App\Models\Application;
use App\Models\Department;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Counts and averages for the Insights page. Everything is aggregated in
 * SQL and returned as plain numbers and labels: no application, student
 * or user row is ever loaded, so nothing personal can reach the page.
 * The finished report is cached for a few minutes per scope and period.
 */
class InsightsReport
{
    public const CACHE_SECONDS = 300;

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
            $user->loadMissing('faculty');

            return new self(
                array_values(Department::query()->where('faculty_id', $user->faculty_id)->pluck('id')->map(fn ($id): int => (int) $id)->all()),
                'faculty.'.$user->faculty_id,
                (string) $user->faculty?->name,
                true,
                $range,
            );
        }

        $user->loadMissing('department');

        return new self(
            [(int) $user->department_id],
            'department.'.$user->department_id,
            (string) $user->department?->name,
            false,
            $range,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return Cache::remember(
            'insights.'.$this->scopeKey.'.'.$this->range->value,
            self::CACHE_SECONDS,
            fn (): array => $this->compute(),
        );
    }

    /**
     * The three numbers for the dashboard card, always for this semester.
     *
     * @return array{pending: int, average_seconds: int|null, this_week: int}
     */
    public function dashboardCard(): array
    {
        return Cache::remember(
            'insights.card.'.$this->scopeKey,
            self::CACHE_SECONDS,
            function (): array {
                $summary = $this->summary(InsightsRange::ThisSemester->start());

                return [
                    'pending' => $summary['pending'],
                    'average_seconds' => $summary['average_seconds'],
                    'this_week' => $this->base(CarbonImmutable::now()->startOfWeek())->count(),
                ];
            },
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function compute(): array
    {
        $now = CarbonImmutable::now();
        $start = $this->range->start($now);
        $previous = $this->range->previous($now);

        $report = [
            'scope' => $this->scopeName,
            'is_faculty' => $this->isFaculty,
            'summary' => $this->summary($start),
            'previous' => $previous ? $this->summary($previous[0], $previous[1]) : null,
            'by_status' => $this->byStatus($start),
            'by_category' => $this->byCategory($start),
            'pending_by_stage' => $this->pendingByStage($start),
            'by_program' => $this->byProgram($start),
            'by_batch' => $this->byBatch($start),
            'weekly' => $this->weekly($now),
        ];

        if ($this->isFaculty) {
            $report['departments'] = $this->departments($start);
            $report['department_stages'] = $this->departmentStages($start);
        }

        return $report;
    }

    /**
     * @return Builder<Application>
     */
    private function base(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): Builder
    {
        return Application::query()
            ->withoutGlobalScopes()
            ->whereIn('applications.department_id', $this->departmentIds)
            ->when($from, fn (Builder $query) => $query->where('applications.created_at', '>=', $from))
            ->when($to, fn (Builder $query) => $query->where('applications.created_at', '<', $to));
    }

    /**
     * @return list<string>
     */
    private static function finishedValues(): array
    {
        return array_map(fn (ApplicationStatus $status): string => $status->value, ApplicationStatus::finished());
    }

    /**
     * The aggregate columns shared by the summary and the department
     * comparison. "Resolved" is resolved plus closed; pending is what is
     * still open with staff, and waiting on the student is counted apart.
     *
     * @param  Builder<Application>  $query
     * @return Builder<Application>
     */
    private function withAggregates(Builder $query): Builder
    {
        $seconds = self::secondsBetween('applications.created_at', 'applications.finished_at');

        return $query
            ->selectRaw('COUNT(*) as submitted')
            ->selectRaw("COALESCE(SUM(CASE WHEN applications.status IN ('resolved','closed') THEN 1 ELSE 0 END), 0) as resolved")
            ->selectRaw("COALESCE(SUM(CASE WHEN applications.status = 'info_required' THEN 1 ELSE 0 END), 0) as waiting")
            ->selectRaw("COALESCE(SUM(CASE WHEN applications.status NOT IN ('resolved','closed','rejected') AND applications.status <> 'info_required' THEN 1 ELSE 0 END), 0) as pending")
            ->selectRaw("AVG(CASE WHEN applications.status IN ('resolved','closed') AND applications.finished_at IS NOT NULL THEN {$seconds} END) as average_seconds");
    }

    /**
     * @return array{submitted: int, resolved: int, pending: int, waiting: int, average_seconds: int|null}
     */
    private function summary(?CarbonImmutable $from, ?CarbonImmutable $to = null): array
    {
        $row = $this->withAggregates($this->base($from, $to))->toBase()->first();

        return self::numbers($row);
    }

    /**
     * @return array{submitted: int, resolved: int, pending: int, waiting: int, average_seconds: int|null}
     */
    private static function numbers(?object $row): array
    {
        return [
            'submitted' => (int) ($row->submitted ?? 0),
            'resolved' => (int) ($row->resolved ?? 0),
            'pending' => (int) ($row->pending ?? 0),
            'waiting' => (int) ($row->waiting ?? 0),
            'average_seconds' => ($row->average_seconds ?? null) === null ? null : (int) round((float) $row->average_seconds),
        ];
    }

    /**
     * @return list<array{key: string, label: string, count: int}>
     */
    private function byStatus(?CarbonImmutable $from): array
    {
        $counts = $this->base($from)
            ->selectRaw('applications.status as status, COUNT(*) as total')
            ->groupBy('applications.status')
            ->toBase()
            ->pluck('total', 'status');

        $rows = [];

        foreach (ApplicationStatus::cases() as $status) {
            $rows[] = [
                'key' => $status->value,
                'label' => $status === ApplicationStatus::InfoRequired ? 'Waiting on student' : ucfirst(str_replace('_', ' ', $status->value)),
                'count' => (int) ($counts[$status->value] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{label: string, count: int}>
     */
    private function byCategory(?CarbonImmutable $from): array
    {
        return $this->labelledCounts(
            $this->base($from)
                ->join('application_categories', 'application_categories.id', '=', 'applications.category_id')
                ->selectRaw('application_categories.name as label, COUNT(*) as total')
                ->groupBy('application_categories.name')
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
        return $this->labelledCounts(
            $this->base($from)
                ->join('students', 'students.id', '=', 'applications.student_id')
                ->join('programs', 'programs.id', '=', 'students.program_id')
                ->selectRaw('programs.code as label, COUNT(*) as total')
                ->groupBy('programs.code')
                ->orderByDesc('total')
                ->orderBy('label'),
        );
    }

    /**
     * @return list<array{label: string, count: int}>
     */
    private function byBatch(?CarbonImmutable $from): array
    {
        return $this->labelledCounts(
            $this->base($from)
                ->join('students', 'students.id', '=', 'applications.student_id')
                ->selectRaw('students.batch as label, COUNT(*) as total')
                ->groupBy('students.batch')
                ->orderByDesc('total')
                ->orderBy('label')
                ->limit(8),
        );
    }

    /**
     * @param  Builder<Application>  $query
     * @return list<array{label: string, count: int}>
     */
    private function labelledCounts(Builder $query): array
    {
        return array_values($query->toBase()->get()
            ->map(fn (object $row): array => ['label' => (string) ($row->label ?? '-'), 'count' => (int) $row->total])
            ->all());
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
     * Open applications by who holds them; waiting on the student is its
     * own bucket and is not counted as stuck with staff.
     *
     * @return array{stages: list<array{label: string, count: int}>, waiting: int}
     */
    private function pendingByStage(?CarbonImmutable $from): array
    {
        $counts = $this->base($from)
            ->whereNotIn('applications.status', self::finishedValues())
            ->selectRaw(self::stageExpression().' as stage, COUNT(*) as total')
            ->groupBy(DB::raw(self::stageExpression()))
            ->toBase()
            ->pluck('total', 'stage');

        $stages = [];

        foreach (self::STAGES as $key => $label) {
            $stages[] = ['label' => $label, 'count' => (int) ($counts[$key] ?? 0)];
        }

        return ['stages' => $stages, 'waiting' => (int) ($counts['waiting'] ?? 0)];
    }

    /**
     * Submissions per week for the last twelve weeks, oldest first. Days
     * are counted in SQL and folded into weeks here (at most 84 rows).
     *
     * @return list<array{label: string, count: int, current: bool}>
     */
    private function weekly(CarbonImmutable $now): array
    {
        $firstWeek = $now->startOfWeek()->subWeeks(self::TREND_WEEKS - 1);

        $perDay = $this->base($firstWeek)
            ->selectRaw('DATE(applications.created_at) as day, COUNT(*) as total')
            ->groupBy(DB::raw('DATE(applications.created_at)'))
            ->toBase()
            ->pluck('total', 'day');

        $weeks = [];

        for ($i = 0; $i < self::TREND_WEEKS; $i++) {
            $weekStart = $firstWeek->addWeeks($i);
            $count = 0;

            for ($day = 0; $day < 7; $day++) {
                $count += (int) ($perDay[$weekStart->addDays($day)->toDateString()] ?? 0);
            }

            $weeks[] = [
                'label' => $weekStart->format('j M'),
                'count' => $count,
                'current' => $i === self::TREND_WEEKS - 1,
            ];
        }

        return $weeks;
    }

    /**
     * One comparison row per department of the Dean's faculty.
     *
     * @return list<array{name: string, submitted: int, resolved: int, pending: int, waiting: int, average_seconds: int|null}>
     */
    private function departments(?CarbonImmutable $from): array
    {
        $stats = $this->withAggregates($this->base($from)->selectRaw('applications.department_id as department_id'))
            ->groupBy('applications.department_id')
            ->toBase()
            ->get()
            ->keyBy('department_id');

        return array_values(Department::query()
            ->whereIn('id', $this->departmentIds)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->map(fn (string $name, int $id): array => ['name' => $name] + self::numbers($stats[$id] ?? null))
            ->all());
    }

    /**
     * Pending applications per department split by stage, for the
     * stacked bars. Waiting on the student is left out of the stages.
     *
     * @return list<array{name: string, stages: array<string, int>}>
     */
    private function departmentStages(?CarbonImmutable $from): array
    {
        $rows = $this->base($from)
            ->whereNotIn('applications.status', self::finishedValues())
            ->where('applications.status', '<>', ApplicationStatus::InfoRequired->value)
            ->selectRaw('applications.department_id as department_id, '.self::stageExpression().' as stage, COUNT(*) as total')
            ->groupBy('applications.department_id', DB::raw(self::stageExpression()))
            ->toBase()
            ->get()
            ->groupBy('department_id');

        return array_values(Department::query()
            ->whereIn('id', $this->departmentIds)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->map(function (string $name, int $id) use ($rows): array {
                $stages = array_fill_keys(array_keys(self::STAGES), 0);

                foreach ($rows[$id] ?? [] as $row) {
                    $stages[$row->stage] = (int) $row->total;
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
    private static function secondsBetween(string $from, string $to): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "(strftime('%s', {$to}) - strftime('%s', {$from}))"
            : "TIMESTAMPDIFF(SECOND, {$from}, {$to})";
    }
}
