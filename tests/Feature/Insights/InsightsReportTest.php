<?php

use App\Enums\ApplicationStatus;
use App\Enums\ForwardTarget;
use App\Enums\InsightsRange;
use App\Models\Application;
use App\Models\Department;
use App\Models\Faculty;
use App\Support\InsightsReport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    createRoles();
});

/**
 * An application in the department with the given status, forward target
 * and age in days.
 *
 * @param  array<string, mixed>  $attributes
 */
function insightApplication(Department $department, ApplicationStatus $status = ApplicationStatus::Submitted, ?ForwardTarget $target = null, int $daysAgo = 1, array $attributes = []): Application
{
    $application = createApplicationInDepartment($department, createStudentUser($department));

    $application->forceFill(array_merge([
        'status' => $status,
        'forwarded_to' => $target,
        'created_at' => now()->subDays($daysAgo),
    ], $attributes))->save();

    return $application;
}

/**
 * @return array<string, mixed>
 */
function insightReport(Department|Faculty $scope, InsightsRange $range = InsightsRange::Days90): array
{
    $user = $scope instanceof Faculty ? createDean($scope) : createHod($scope);

    return InsightsReport::forUser($user, $range)->build();
}

test('the summary counts submitted, resolved, pending and waiting on student apart', function () {
    $department = Department::factory()->create();

    insightApplication($department, ApplicationStatus::Submitted);
    insightApplication($department, ApplicationStatus::InProgress, ForwardTarget::Hod);
    insightApplication($department, ApplicationStatus::InfoRequired);
    insightApplication($department, ApplicationStatus::Resolved, null, 5, ['finished_at' => now()->subDays(4)]);
    insightApplication($department, ApplicationStatus::Rejected, null, 5, ['finished_at' => now()->subDays(4)]);

    $summary = insightReport($department)['summary'];

    expect($summary['submitted'])->toBe(5)
        ->and($summary['pending'])->toBe(2)
        ->and($summary['waiting'])->toBe(1)
        ->and($summary['resolved'])->toBe(1)
        ->and($summary['average_seconds'])->toBe(86400);
});

test('pending applications are grouped by who holds them and waiting on student is its own bucket', function () {
    $department = Department::factory()->create();

    insightApplication($department, ApplicationStatus::UnderReview);
    insightApplication($department, ApplicationStatus::UnderReview, ForwardTarget::AdminOfficer);
    insightApplication($department, ApplicationStatus::UnderReview, ForwardTarget::Hod);
    insightApplication($department, ApplicationStatus::UnderReview, ForwardTarget::Dean);
    insightApplication($department, ApplicationStatus::UnderReview, ForwardTarget::Registrar);
    insightApplication($department, ApplicationStatus::UnderReview, ForwardTarget::Office);
    insightApplication($department, ApplicationStatus::InfoRequired, ForwardTarget::Hod);
    insightApplication($department, ApplicationStatus::Closed, ForwardTarget::Hod);

    $stages = insightReport($department)['pending_by_stage'];

    expect(collect($stages['stages'])->pluck('count', 'label')->all())->toBe([
        'Admin Officer' => 2,
        'HOD' => 1,
        'Dean' => 1,
        'Registrar and offices' => 2,
    ])->and($stages['waiting'])->toBe(1);
});

test('only the chosen period is counted and the previous period is compared', function () {
    $department = Department::factory()->create();

    insightApplication($department, daysAgo: 5);
    insightApplication($department, daysAgo: 10);
    insightApplication($department, daysAgo: 40);
    insightApplication($department, daysAgo: 100);

    $report = insightReport($department, InsightsRange::Days30);

    expect($report['summary']['submitted'])->toBe(2)
        ->and($report['previous']['submitted'])->toBe(1)
        ->and(insightReport($department, InsightsRange::All)['previous'])->toBeNull();
});

test('breakdowns cover category, program, batch and the weekly trend without any names', function () {
    $department = Department::factory()->create();
    insightApplication($department, daysAgo: 1);
    insightApplication($department, daysAgo: 1);

    $report = insightReport($department);

    expect($report['by_category'])->toHaveCount(2)
        ->and(array_sum(array_column($report['by_program'], 'count')))->toBe(2)
        ->and(array_sum(array_column($report['by_batch'], 'count')))->toBe(2)
        ->and($report['weekly'])->toHaveCount(InsightsReport::TREND_WEEKS)
        ->and(array_sum(array_column($report['weekly'], 'count')))->toBe(2)
        ->and(last($report['weekly'])['current'])->toBeTrue();

    expect(json_encode($report))->not->toContain('@');
});

test('a department report never includes another department', function () {
    $mine = Department::factory()->create();
    $other = Department::factory()->create();

    insightApplication($mine);
    insightApplication($other);
    insightApplication($other);

    expect(insightReport($mine)['summary']['submitted'])->toBe(1)
        ->and(insightReport($other)['summary']['submitted'])->toBe(2);
});

test('a dean sees the whole faculty with a department comparison and not other faculties', function () {
    $faculty = Faculty::factory()->create();
    $se = Department::factory()->create(['faculty_id' => $faculty->id, 'name' => 'Software Engineering']);
    $cs = Department::factory()->create(['faculty_id' => $faculty->id, 'name' => 'Computer Science']);
    $outside = Department::factory()->create();

    insightApplication($se, ApplicationStatus::UnderReview, ForwardTarget::Dean);
    insightApplication($se, ApplicationStatus::UnderReview);
    insightApplication($cs, ApplicationStatus::UnderReview, ForwardTarget::Hod);
    insightApplication($outside);

    $report = insightReport($faculty);

    expect($report['is_faculty'])->toBeTrue()
        ->and($report['summary']['submitted'])->toBe(3)
        ->and(collect($report['departments'])->pluck('submitted', 'name')->all())->toBe(['Computer Science' => 1, 'Software Engineering' => 2])
        ->and(collect($report['department_stages'])->firstWhere('name', 'Software Engineering')['stages'])->toBe([
            'admin_officer' => 1, 'hod' => 0, 'dean' => 1, 'registrar_offices' => 0,
        ]);
});

test('the number of queries does not grow with the number of applications', function () {
    $department = Department::factory()->create();
    $hod = createHod($department);

    $countQueries = function () use ($hod): int {
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        InsightsReport::forUser($hod->fresh(), InsightsRange::Days90)->build();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    insightApplication($department);
    $few = $countQueries();

    foreach (range(1, 15) as $i) {
        insightApplication($department, ApplicationStatus::InProgress, ForwardTarget::Hod, $i);
    }

    expect($countQueries())->toBe($few)
        ->and($few)->toBeLessThanOrEqual(12);
});

test('the report is cached for the scope and period', function () {
    $department = Department::factory()->create();
    $hod = createHod($department);
    insightApplication($department);

    expect(InsightsReport::forUser($hod, InsightsRange::Days90)->build()['summary']['submitted'])->toBe(1);

    insightApplication($department);

    expect(InsightsReport::forUser($hod, InsightsRange::Days90)->build()['summary']['submitted'])->toBe(1);
});

test('this semester starts at the most recent term start', function () {
    $this->travelTo(now()->setDate(2026, 11, 9));

    expect(InsightsRange::ThisSemester->start()->toDateString())->toBe('2026-08-01');

    $this->travelTo(now()->setDate(2026, 3, 9));

    expect(InsightsRange::ThisSemester->start()->toDateString())->toBe('2026-02-01');
});
