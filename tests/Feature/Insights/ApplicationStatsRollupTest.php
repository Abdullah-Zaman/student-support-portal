<?php

use App\Enums\ApplicationStatus;
use App\Enums\RoleName;
use App\Livewire\Insights\Index;
use App\Models\Application;
use App\Models\Department;
use App\Models\Faculty;
use App\Support\ApplicationStatsRollup;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

/**
 * The rollup totals next to a direct count of the applications.
 *
 * @return array{rollup: array<string, int>, direct: array<string, int>}
 */
function rollupVersusDirect(Department $department): array
{
    $rollup = DB::table(ApplicationStatsRollup::TABLE)->where('department_id', $department->id)
        ->selectRaw('COALESCE(SUM(submitted),0) as submitted, COALESCE(SUM(resolved),0) as resolved, COALESCE(SUM(rejected),0) as rejected, COALESCE(SUM(resolution_seconds),0) as seconds')
        ->first();

    $applications = Application::withoutGlobalScopes()->where('department_id', $department->id)->get();
    $resolved = $applications->filter(fn (Application $a) => in_array($a->status, [ApplicationStatus::Resolved, ApplicationStatus::Closed], true));

    return [
        'rollup' => ['submitted' => (int) $rollup->submitted, 'resolved' => (int) $rollup->resolved, 'rejected' => (int) $rollup->rejected, 'seconds' => (int) $rollup->seconds],
        'direct' => [
            'submitted' => $applications->count(),
            'resolved' => $resolved->count(),
            'rejected' => $applications->where('status', ApplicationStatus::Rejected)->count(),
            'seconds' => (int) $resolved->sum(fn (Application $a) => $a->finished_at ? $a->created_at->diffInSeconds($a->finished_at, true) : 0),
        ],
    ];
}

test('the rollup matches a direct count after create, status change, reopen and delete', function () {
    $department = Department::factory()->create();
    $student = createStudentUser($department);

    $first = createApplicationInDepartment($department, $student);
    $second = createApplicationInDepartment($department, $student);
    $third = createApplicationInDepartment($department, $student);
    $check = fn () => tap(rollupVersusDirect($department), fn ($r) => expect($r['rollup'])->toBe($r['direct']));

    $check();
    expect(rollupVersusDirect($department)['rollup']['submitted'])->toBe(3);

    $first->forceFill(['created_at' => now()->subDays(3)])->save();
    $first->status = ApplicationStatus::Resolved;
    $first->save();
    $second->status = ApplicationStatus::Rejected;
    $second->save();
    $check();
    expect(rollupVersusDirect($department)['rollup'])->toMatchArray(['resolved' => 1, 'rejected' => 1]);

    $first->status = ApplicationStatus::Closed;
    $first->save();
    $check();

    $first->status = ApplicationStatus::InProgress;
    $first->save();
    $check();
    expect(rollupVersusDirect($department)['rollup'])->toMatchArray(['resolved' => 0, 'seconds' => 0]);

    $third->delete();
    $check();
    expect(rollupVersusDirect($department)['rollup']['submitted'])->toBe(2);
});

test('the nightly rebuild repairs a drifted rollup and reports how many rows were wrong', function () {
    $department = Department::factory()->create();
    createApplicationInDepartment($department, createStudentUser($department));

    DB::table(ApplicationStatsRollup::TABLE)->update(['submitted' => 99]);
    DB::table(ApplicationStatsRollup::TABLE)->insert(['date' => '2020-01-01', 'department_id' => $department->id, 'category_id' => 1, 'submitted' => 5]);

    expect(ApplicationStatsRollup::rebuild())->toBe(2);

    $r = rollupVersusDirect($department);
    expect($r['rollup'])->toBe($r['direct'])
        ->and(ApplicationStatsRollup::rebuild())->toBe(0);

    $this->artisan('insights:rebuild')->assertSuccessful();
});

test('the super admin can preview any department or faculty with every switch off', function () {
    $faculty = Faculty::factory()->create(['name' => 'Faculty of CS and IT']);
    $se = Department::factory()->create(['faculty_id' => $faculty->id, 'name' => 'Software Engineering']);
    createApplicationInDepartment($se, createStudentUser($se));
    $superAdmin = createSuperAdmin();

    $this->actingAs($superAdmin)->get(route('super-admin.insights.preview'))->assertOk()->assertSee('Preview only');

    Livewire::actingAs($superAdmin)->test(Index::class)
        ->set('scope', 'department:'.$se->id)
        ->assertSee('Software Engineering')
        ->assertSeeHtml('data-test="kpi-submitted">1<')
        ->set('scope', 'faculty:'.$faculty->id)
        ->assertSee('Faculty of CS and IT')
        ->assertSeeHtml('data-test="department-comparison"');

    $this->actingAs($superAdmin)->get(route('super-admin.settings.edit'))->assertSee('Preview Insights');
});

test('only the super admin can open the preview', function () {
    $department = Department::factory()->create();

    foreach ([createAdminOfficer($department), createHod($department), createStudentUser($department)] as $user) {
        $this->actingAs($user)->get(route('super-admin.insights.preview'))->assertForbidden();
    }

    expect(RoleName::SuperAdmin->value)->toBe('super_admin');
});
