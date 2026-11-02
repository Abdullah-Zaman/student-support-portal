<?php

use App\Enums\CorrespondenceType;
use App\Livewire\Admin\Applications\Index;
use App\Models\Application;
use App\Models\ApplicationCategory;
use App\Models\ApplicationCounter;
use App\Models\CorrespondenceMessage;
use App\Models\Department;
use App\Support\Correspondence\CorrespondenceEmailBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

function submitApplicationIn(Department $department): Application
{
    $student = createStudentUser($department);
    $category = ApplicationCategory::factory()->create(['department_id' => $department->id]);

    return Application::createWithApplicationNumber([
        'student_id' => $student->student->id,
        'department_id' => $department->id,
        'category_id' => $category->id,
        'subject' => 'Numbered subject',
        'body' => 'Body text.',
        'semester_at_submission' => 3,
    ]);
}

test('the first application of a department in a year gets 000001', function () {
    $this->travelTo('2026-03-10 10:00:00');
    $department = Department::factory()->create(['code' => 'se']);

    expect(submitApplicationIn($department)->application_no)->toBe('SE-2026-000001')
        ->and(submitApplicationIn($department)->application_no)->toBe('SE-2026-000002');
});

test('numbering is separate per department and restarts each year', function () {
    $this->travelTo('2026-12-31 20:00:00');
    $se = Department::factory()->create(['code' => 'SE']);
    $cs = Department::factory()->create(['code' => 'CS']);

    submitApplicationIn($se);
    submitApplicationIn($se);

    expect(submitApplicationIn($cs)->application_no)->toBe('CS-2026-000001');

    $this->travelTo('2027-01-02 09:00:00');

    expect(submitApplicationIn($se)->application_no)->toBe('SE-2027-000001')
        ->and(submitApplicationIn($cs)->application_no)->toBe('CS-2027-000001');
});

test('the year follows the app timezone', function () {
    $this->travelTo(now('UTC')->setDate(2026, 12, 31)->setTime(20, 0));
    $department = Department::factory()->create(['code' => 'SE']);

    expect(submitApplicationIn($department)->application_no)->toStartWith('SE-2027-');
});

test('creations in the same instant never share a number', function () {
    $this->travelTo('2026-03-10 10:00:00');
    $department = Department::factory()->create(['code' => 'SE']);

    $numbers = collect(range(1, 5))->map(fn () => submitApplicationIn($department)->application_no);

    expect($numbers->unique())->toHaveCount(5)
        ->and(ApplicationCounter::query()->where('department_id', $department->id)->sole()->last_number)->toBe(5);
});

test('the database refuses a duplicate application number', function () {
    $department = Department::factory()->create(['code' => 'SE']);
    $application = submitApplicationIn($department);
    $other = submitApplicationIn($department);

    expect(fn () => $other->update(['application_no' => $application->application_no]))
        ->toThrow(QueryException::class);
});

test('an application cannot be created for a department without a code', function () {
    $department = Department::factory()->create(['code' => '']);

    expect(fn () => submitApplicationIn($department))->toThrow(ValidationException::class);
    expect(Application::query()->count())->toBe(0);
});

test('a staff search finds an application by its number', function () {
    $department = Department::factory()->create(['code' => 'SE']);
    $admin = createAdminOfficer($department);
    $application = submitApplicationIn($department);
    submitApplicationIn($department);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->set('search', $application->application_no)
        ->assertSee($application->application_no)
        ->assertDontSee('SE-'.now()->year.'-000002');
});

test('email subjects carry the new number', function () {
    $department = Department::factory()->create(['code' => 'SE']);
    $application = submitApplicationIn($department);
    $message = new CorrespondenceMessage(['type' => CorrespondenceType::Forward]);
    $message->setRelation('application', $application);

    expect(CorrespondenceEmailBuilder::subject($message))->toBe("Fwd: Numbered subject ({$application->application_no})")
        ->and($application->application_no)->toMatch('/^SE-\d{4}-\d{6}$/');
});
