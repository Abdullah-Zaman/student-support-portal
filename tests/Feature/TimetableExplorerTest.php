<?php

use App\Livewire\Admin\Timetables\Explorer;
use App\Livewire\Admin\Timetables\Index;
use App\Livewire\Student\TimetableExplorer as StudentExplorer;
use App\Models\Department;
use App\Models\Student;
use App\Models\TimetableClass;
use App\Models\TimetableVersion;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    $this->department = Department::factory()->create();
    $this->version = TimetableVersion::factory()->published()->create(['department_id' => $this->department->id]);
});

function addClass(TimetableVersion $version, array $attributes, array $sections = ['BSSE-3A']): TimetableClass
{
    return TimetableClass::factory()->forSections($sections)->create([
        'timetable_version_id' => $version->id,
        'ends_at' => '09:20',
        ...$attributes,
    ]);
}

function seedTimetable(TimetableVersion $version): void
{
    addClass($version, ['day' => 1, 'starts_at' => '08:00', 'ends_at' => '09:20', 'room' => 'Lecture Room # 22', 'course' => 'Operating Systems (Theory)', 'teacher' => 'Mr. Ali Khan']);
    addClass($version, ['day' => 1, 'starts_at' => '09:30', 'ends_at' => '10:50', 'room' => 'Lecture Room # 23', 'course' => 'Operating Systems (Lab)', 'teacher' => '  mr.  ali KHAN ']);
    addClass($version, ['day' => 2, 'starts_at' => '08:00', 'ends_at' => '09:20', 'room' => 'Lecture Room # 22', 'course' => 'Databases', 'teacher' => 'Ms. Sara'], ['BSSE-5B']);
    addClass($version, ['day' => 3, 'starts_at' => '09:30', 'ends_at' => '10:50', 'room' => 'Lecture Room # 24', 'course' => 'Databases', 'teacher' => 'Ms. Sara'], ['BSSE-5B']);
}

test('only admin officers of the department and super admins may explore', function (string $who, bool $allowed) {
    $user = match ($who) {
        'admin' => createAdminOfficer($this->department),
        'super' => createSuperAdmin(),
        'other_admin' => createAdminOfficer(),
        'hod' => createHod($this->department),
        'dean' => createDean(),
        'student' => createStudentUser($this->department),
    };

    expect($user->can('explore', [TimetableVersion::class, $this->department->id]))->toBe($allowed);
})->with([
    ['admin', true], ['super', true], ['other_admin', false], ['hod', true], ['dean', false], ['student', true],
]);

test('deans and students cannot mount the explorer', function () {
    Livewire::actingAs(createDean())->test(Explorer::class)->assertForbidden();
    Livewire::actingAs(createStudentUser($this->department))->test(Explorer::class)->assertForbidden();
});

test('the department explorer page opens for every signed-in role and shows their department', function (string $who) {
    seedTimetable($this->version);
    $other = TimetableVersion::factory()->published()->create();
    addClass($other, ['day' => 1, 'course' => 'Other Department Course', 'teacher' => 'Mr. Other']);

    $user = match ($who) {
        'student' => createStudentUser($this->department),
        'admin' => createAdminOfficer($this->department),
        'hod' => createHod($this->department),
        'dean' => createDean($this->department->faculty),
        'super' => createSuperAdmin(),
    };

    $this->actingAs($user)->get(route('student.timetable.explorer'))->assertOk()->assertSee('Welcome back!');
    Livewire::actingAs($user)->test(StudentExplorer::class)->assertOk();

    if ($who !== 'super') {
        Livewire::actingAs($user)->test(StudentExplorer::class)
            ->set('mode', 'subject')->set('term', 'other department')->assertDontSee('Other Department Course');
    }
})->with(['student', 'admin', 'hod', 'dean', 'super']);

test('the explorer shows a weekly grid by default and can switch to daily and list views', function () {
    seedTimetable($this->version);
    $student = createStudentUser($this->department);

    $component = Livewire::actingAs($student)->test(StudentExplorer::class)
        ->assertSet('display', 'weekly')
        ->assertSeeHtml('data-test="week-grid"')
        ->assertDontSee('Enter a search term')
        ->assertSee('Databases')
        ->assertSee('Operating Systems');

    expect($component->get('gridClasses'))->toHaveCount(4);

    $component->set('mode', 'teacher')->set('term', 'ali')
        ->assertSeeHtml('data-test="week-grid"')
        ->assertSee('Operating Systems')
        ->assertSee('Lecture Room # 22')
        ->assertSee('Sat');

    expect($component->get('gridClasses'))->toHaveCount(2);

    $component->set('display', 'daily')->set('day', '1')
        ->assertSeeHtml('data-test="week-grid"')
        ->assertDontSee('Sat')
        ->assertSee('Operating Systems');

    $component->set('display', 'list')
        ->assertDontSeeHtml('data-test="week-grid"')
        ->assertSee('Classes per week');

    $component->set('display', 'nonsense')->assertSet('display', 'weekly');
});

test('the weekly grid draws a current time line in today\'s column', function () {
    $this->travelTo(now()->startOfWeek()->setTime(10, 15));
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->set('mode', 'teacher')->set('term', 'ali')
        ->assertSeeHtml('data-test="now-line"');

    $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(20, 0));

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->set('mode', 'teacher')->set('term', 'ali')
        ->assertDontSeeHtml('data-test="now-line"');
});

test('the sidebar lists the next three classes, running one included', function () {
    $this->travelTo(now()->startOfWeek()->setTime(10, 0));
    addClass($this->version, ['day' => 1, 'starts_at' => '08:00', 'ends_at' => '09:20', 'room' => 'R1', 'course' => 'Past Class', 'teacher' => 'Mr. A']);
    addClass($this->version, ['day' => 1, 'starts_at' => '09:30', 'ends_at' => '10:50', 'room' => 'R2', 'course' => 'Running Class (Lab)', 'teacher' => 'Mr. A']);
    addClass($this->version, ['day' => 1, 'starts_at' => '11:00', 'ends_at' => '12:20', 'room' => 'R3', 'course' => 'Later Today', 'teacher' => 'Mr. B']);
    addClass($this->version, ['day' => 2, 'starts_at' => '08:00', 'ends_at' => '09:20', 'room' => 'R4', 'course' => 'Tomorrow Class', 'teacher' => 'Mr. B']);
    addClass($this->version, ['day' => 3, 'starts_at' => '08:00', 'ends_at' => '09:20', 'room' => 'R5', 'course' => 'Too Far', 'teacher' => 'Mr. B']);

    Livewire::actingAs(createAdminOfficer($this->department))->test(StudentExplorer::class)
        ->tap(fn ($component) => expect($component->get('upcoming')->map(fn ($entry) => $entry['class']->course)->all())
            ->toBe(['Running Class (Lab)', 'Later Today', 'Tomorrow Class']))
        ->assertSee('Upcoming Classes')
        ->assertSee('Tomorrow');
});

test('a student with a section sees only their own upcoming classes', function () {
    $this->travelTo(now()->startOfWeek()->setTime(7, 0));
    addClass($this->version, ['day' => 1, 'starts_at' => '08:00', 'ends_at' => '09:20', 'course' => 'Mine'], ['BSSE-5B']);
    addClass($this->version, ['day' => 1, 'starts_at' => '09:30', 'ends_at' => '10:50', 'course' => 'Not Mine'], ['BSSE-3A']);
    $student = createStudentUser($this->department);
    $student->student->update(['section' => 'BSSE-5B']);

    Livewire::actingAs($student)->test(StudentExplorer::class)
        ->tap(fn ($component) => expect($component->get('upcoming')->map(fn ($entry) => $entry['class']->course)->all())->toBe(['Mine']))
        ->assertSee('My Upcoming Classes');
});

test('the faculty directory shows the busiest teachers and a click searches for them', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->assertSeeHtml('data-test="faculty-directory"')
        ->tap(fn ($component) => expect($component->get('busiestTeachers')->pluck('name')->all())->toBe(['Mr. Ali Khan', 'Ms. Sara']))
        ->assertSee('AK')
        ->call('searchTeacher', 'Ms. Sara')
        ->assertSet('mode', 'teacher')
        ->assertSet('term', 'Ms. Sara')
        ->assertSee('Databases');
});

test('quick actions switch the search and link by role', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->assertSeeHtml('data-test="quick-actions"')
        ->call('showFreeSlots')
        ->assertSet('mode', 'room')
        ->assertSet('display', 'list')
        ->tap(fn ($component) => expect($component->get('quickLinks'))->toBe([
            'timetable' => route('student.timetable'),
            'support' => route('student.applications.create'),
        ]));

    Livewire::actingAs(createHod($this->department))->test(StudentExplorer::class)
        ->tap(fn ($component) => expect($component->get('quickLinks'))->toBe(['timetable' => null, 'support' => route('support.create')]));
});

test('the quick actions have no counseling button', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->assertSeeHtml('data-test="quick-actions"')
        ->assertDontSee('Counseling');
});

test('the daily grid shows the whole day by default and a search filters it', function () {
    $this->travelTo(Carbon::parse('2026-12-02 10:00:00'));
    seedTimetable($this->version);

    $component = Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->set('display', 'daily')
        ->assertSee('Wednesday, 2 Dec 2026')
        ->assertSee('Databases');

    expect($component->get('gridClasses')->pluck('course')->all())->toBe(['Databases']);

    $component->set('term', 'nobody')->assertSee('No matches found.');
});

test('the grid draws every match of a search, not just the first ten', function () {
    foreach (range(1, 12) as $number) {
        addClass($this->version, ['day' => 1, 'starts_at' => '08:00', 'room' => "Room $number", 'course' => "Course $number", 'teacher' => "Mr. Teacher $number"]);
    }

    $component = Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->set('mode', 'teacher')->set('term', 'teacher');

    expect($component->get('results')['items'])->toHaveCount(10)
        ->and($component->get('gridClasses'))->toHaveCount(12);
});

test('the weekly date bar moves by weeks, shows the range and returns to today', function () {
    $this->travelTo(Carbon::parse('2026-12-02 10:00:00'));
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->set('term', 'ali')
        ->assertSee('30 Nov – 6 Dec, 2026')
        ->assertSee('Mon')
        ->assertSeeHtml('aria-current="date"')
        ->call('next')->assertSee('7 Dec – 13 Dec, 2026')->assertDontSeeHtml('aria-current="date"')->assertDontSeeHtml('data-test="now-line"')
        ->call('previous')->call('previous')->assertSee('23 Nov – 29 Nov, 2026')
        ->call('goToToday')->assertSet('offset', 0)->assertSee('30 Nov – 6 Dec, 2026');

    $this->travelTo(Carbon::parse('2026-12-30 10:00:00'));

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->assertSee('28 Dec 2026 – 3 Jan 2027');
});

test('the daily date bar moves by days and a day pill jumps within the shown week', function () {
    $this->travelTo(Carbon::parse('2026-12-02 10:00:00'));
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->set('display', 'daily')
        ->assertSee('Wednesday, 2 Dec 2026')
        ->call('next')->assertSee('Thursday, 3 Dec 2026')
        ->set('day', '1')->assertSee('Monday, 30 Nov 2026')
        ->call('next')->assertSet('day', '')->assertSee('Tuesday, 1 Dec 2026')
        ->call('goToToday')->assertSee('Wednesday, 2 Dec 2026')
        ->set('display', 'weekly')->assertSet('offset', 0);
});

test('the stat tiles drive the search mode and the all classes list', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->assertSeeHtml('data-test="stat-teachers"')
        ->call('showAllClasses')
        ->assertSet('display', 'list')
        ->assertSet('showAll', true)
        ->assertSee('Operating Systems (Theory)')
        ->assertSee('Databases')
        ->set('term', 'sara')
        ->assertSet('showAll', false)
        ->tap(fn ($component) => expect($component->get('results')['items']->pluck('name')->all())->toBe(['Ms. Sara']));
});

test('guests cannot open the department explorer page', function () {
    $this->get(route('student.timetable.explorer'))->assertRedirect(route('login'));
});

test('hod gets a read-only timetable page for their own department', function () {
    $hod = createHod($this->department);
    seedTimetable($this->version);

    $this->actingAs($hod)->get(route('hod.timetable.index'))
        ->assertOk()
        ->assertSee('Open weekly view')
        ->assertDontSee('Upload and preview')
        ->assertDontSee(route('timetable.download', $this->version->id));
    $this->actingAs($hod)->get(route('hod.timetable.show', $this->version->id))
        ->assertOk()
        ->assertDontSee('Download original');
    $this->actingAs($hod)->get(route('timetable.download', $this->version->id))->assertForbidden();

    $draft = TimetableVersion::factory()->create(['department_id' => $this->department->id]);
    $this->actingAs($hod)->get(route('hod.timetable.show', $draft->id))->assertForbidden();

    $other = TimetableVersion::factory()->published()->create();
    $this->actingAs($hod)->get(route('hod.timetable.show', $other->id))->assertForbidden();
});

test('hod cannot upload or publish from the timetable page', function () {
    $hod = createHod($this->department);
    $draft = TimetableVersion::factory()->create(['department_id' => $this->department->id]);

    Livewire::actingAs($hod)->test(Index::class)
        ->call('uploadTimetable')->assertForbidden();
    Livewire::actingAs($hod)->test(Index::class)
        ->call('publish', $draft->id)->assertForbidden();
});

test('stat tiles count the published timetable', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->assertSet('stats', ['teachers' => 2, 'rooms' => 3, 'sections' => 2, 'subjects' => 2, 'classes' => 4]);
});

test('teacher search merges messy names and shows workload and free days', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->set('mode', 'teacher')->set('term', '  ALI ')
        ->assertSee('Mr. Ali Khan')
        ->assertSee('Classes per week')
        ->tap(function ($component) {
            $teacher = $component->get('results')['items']->first();
            expect($teacher['total'])->toBe(2)
                ->and($teacher['teachingDays'])->toBe(1)
                ->and($teacher['freeDays'])->toBe([2, 3]);
        });
});

test('teacher search puts team-taught classes in the same list as personal classes', function () {
    addClass($this->version, ['day' => 1, 'starts_at' => '08:00', 'room' => 'Lab 1', 'course' => 'Databases', 'teacher' => 'Aimen Fatima']);
    addClass($this->version, ['day' => 2, 'starts_at' => '08:00', 'room' => 'Lab 2', 'course' => 'Technopreneurship', 'teacher' => 'Aimen Fatima, Dr. Ahmed, Mr. Khan']);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->set('mode', 'teacher')->set('term', 'aimen fatima')
        ->assertSee('Technopreneurship')
        ->tap(function ($component) {
            $items = $component->get('results')['items'];
            expect($items)->toHaveCount(1)
                ->and($items->first()['name'])->toBe('Aimen Fatima')
                ->and($items->first()['total'])->toBe(2);
        });
});

test('subject search lists teachers, days, rooms and sections', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->set('mode', 'subject')->set('term', 'databases')
        ->assertSee('Ms. Sara')->assertSee('BSSE-5B')->assertSee('Lecture Room # 24')->assertSee('Tuesday')->assertSee('Wednesday')
        ->assertDontSee('Mr. Ali Khan');
});

test('room search shows booked and free slots', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->set('mode', 'room')->set('term', '22')
        ->assertSee('Operating Systems (Theory)')
        ->assertSeeHtml('data-test="free-slots"')
        ->tap(fn ($c) => expect($c->get('results')['items']->first()['days'][1]['free'])->toBe(['9:30 AM – 10:50 AM']));
});

test('room and day filters combine', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->set('mode', 'room')->set('term', '22')->set('day', '1')
        ->assertSee('Operating Systems (Theory)')
        ->assertDontSee('Databases')
        ->tap(function ($component) {
            $room = $component->get('results')['items']->first();
            expect(array_keys($room['days']))->toBe([1]);
        });
});

test('section search shows that sections week', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->set('mode', 'section')->set('term', 'bsse-5b')
        ->assertSee('Databases')->assertSee('Tuesday')
        ->assertDontSee('Operating Systems');
});

test('section search ignores case, spaces, dashes and underscores and matches partial text', function (string $term) {
    seedTimetable($this->version);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->set('mode', 'section')->set('term', $term)
        ->assertSee('Databases')
        ->assertDontSee('Operating Systems');
})->with(['5B', '5-b', 'bsse 5b', 'BSSE_5-B']);

test('student search shows the timetable of the selected section', function () {
    seedTimetable($this->version);
    $student = createStudentUser($this->department);
    $student->student->update(['section' => 'BSSE-5B']);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->set('mode', 'student')->set('term', strtolower($student->student->registration_no))
        ->assertSee($student->name)
        ->assertSee('Databases')
        ->assertDontSee('Operating Systems');
});

test('student search without a section shows a message', function () {
    seedTimetable($this->version);
    $student = createStudentUser($this->department);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->set('mode', 'student')->set('term', $student->student->registration_no)
        ->assertSee($student->name)
        ->assertSeeHtml('data-test="student-no-section"');
});

test('student search ignores case, spaces and dashes and lists every match', function (string $term) {
    $first = createStudentUser($this->department);
    $second = createStudentUser($this->department);
    $first->student->update(['registration_no' => 'SU92-BSSEM-F22-171']);
    $second->student->update(['registration_no' => 'SU92-BSAIM-F22-171']);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->set('mode', 'student')->set('term', $term)
        ->assertSeeHtml('data-test="student-candidates"')
        ->assertSee($first->name)
        ->assertSee($second->name);
})->with(['F22 171', 'f22-171', 'F22171']);

test('student search finds one student from a long unformatted number', function () {
    $student = createStudentUser($this->department);
    $student->student->update(['registration_no' => 'SU92-BSSEM-F22-171']);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->set('mode', 'student')->set('term', 'su92bssemf22171')
        ->assertSeeHtml('data-test="student-summary"');
});

test('student of another department is reported as not found', function () {
    seedTimetable($this->version);
    $outsider = createStudentUser();

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->set('mode', 'student')->set('term', Student::withoutGlobalScopes()->where('user_id', $outsider->id)->value('registration_no'))
        ->assertSeeHtml('data-test="student-not-found"')
        ->assertDontSee($outsider->name);
});

test('a day alone lists all classes of that day in time order', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->set('day', '1')
        ->assertDontSee('Enter a search term')
        ->assertSeeInOrder(['Operating Systems (Theory)', 'Operating Systems (Lab)'])
        ->assertDontSee('Databases');
});

test('stat tiles open full lists and names open the weekly timetable', function () {
    seedTimetable($this->version);

    $component = Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->call('openListing', 'teachers')
        ->assertSee('Mr. Ali Khan')
        ->assertSee('Ms. Sara')
        ->assertSee('Hours');

    expect($component->get('listingRows')->firstWhere('name', 'Ms. Sara'))->toMatchArray(['total' => 2, 'hours' => 2.7]);

    $component->call('openItem', 'teacher', 'Ms. Sara')
        ->assertSet('listing', '')
        ->assertSet('term', 'Ms. Sara')
        ->assertSee('Databases');

    foreach (['rooms', 'sections', 'subjects', 'classes'] as $kind) {
        $component->call('openListing', $kind)->assertSet('listing', $kind);
    }
});

test('opening a name from a tile list matches it exactly while typing still uses contains', function () {
    addClass($this->version, ['day' => 1, 'starts_at' => '08:00', 'room' => 'Lab 1', 'course' => 'Networks', 'teacher' => 'Ali']);
    addClass($this->version, ['day' => 2, 'starts_at' => '08:00', 'room' => 'Lab 2', 'course' => 'Compilers', 'teacher' => 'Ali Khan']);

    Livewire::actingAs(createAdminOfficer($this->department))->test(Explorer::class)
        ->call('openItem', 'teacher', 'Ali')
        ->assertSee('Networks')
        ->assertDontSee('Compilers')
        ->set('term', 'Ali')
        ->assertSee('Networks')
        ->assertSee('Compilers');
});
