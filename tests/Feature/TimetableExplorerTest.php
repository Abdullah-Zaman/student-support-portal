<?php

use App\Livewire\Admin\Timetables\Explorer;
use App\Livewire\Admin\Timetables\Index;
use App\Livewire\Student\TimetableExplorer as StudentExplorer;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Student;
use App\Models\TimetableClass;
use App\Models\TimetableVersion;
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

    $this->actingAs($user)->get(route('student.timetable.explorer'))->assertOk()->assertSee('SE Department Timetable');
    Livewire::actingAs($user)->test(StudentExplorer::class)->assertOk();

    if ($who !== 'super') {
        Livewire::actingAs($user)->test(StudentExplorer::class)
            ->set('mode', 'subject')->set('term', 'other department')->assertDontSee('Other Department Course');
    }
})->with(['student', 'admin', 'hod', 'dean', 'super']);

test('the explorer opens on the hub and switches between the hub, teacher and section views', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->assertSet('display', 'hub')
        ->assertSeeHtml('data-test="hub-hint"')
        ->set('display', 'teacher')
        ->assertSeeHtml('data-test="teacher-card"')
        ->assertSee('Mr. Ali Khan')
        ->set('display', 'section')
        ->assertSeeHtml('data-test="section-card"')
        ->assertSee('BSSE-5B')
        ->set('display', 'nonsense')
        ->assertSet('display', 'hub');
});

test('teacher schedules list each individual teacher with their week, A to Z', function () {
    seedTimetable($this->version);
    addClass($this->version, ['day' => 4, 'starts_at' => '08:00', 'ends_at' => '09:20', 'course' => 'Team Course', 'teacher' => 'Ms. Sara, Mr.Zed']);

    $component = Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class);
    $teachers = $component->get('teacherSchedules');

    expect($teachers->pluck('name')->all())->toBe(['Mr. Ali Khan', 'Mr. Zed', 'Ms. Sara']);

    $ali = $teachers->firstWhere('name', 'Mr. Ali Khan');
    $sara = $teachers->firstWhere('name', 'Ms. Sara');

    expect($ali['initials'])->toBe('AK')
        ->and($ali['weeklyLectures'])->toBe(2)
        ->and($ali['activeDays'])->toBe(1)
        ->and($sara['weeklyLectures'])->toBe(3)
        ->and($sara['activeDays'])->toBe(3)
        ->and($sara['classes']->pluck('day')->all())->toBe([2, 3, 4]);

    $component->set('mode', 'teacher')->set('term', 'sara');
    expect($component->get('teacherSchedules')->pluck('name')->all())->toBe(['Ms. Sara']);

    $component->set('day', '4');
    expect($component->get('teacherSchedules')->first()['weeklyLectures'])->toBe(1);

    $component->set('day', '')->set('mode', 'room')->set('term', 'sara');
    expect($component->get('teacherSchedules'))->toHaveCount(3);
});

test('the section schedule groups classes by section and can be narrowed', function () {
    seedTimetable($this->version);

    $component = Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class);
    $sections = $component->get('sectionSchedule');

    expect($sections->pluck('name')->all())->toBe(['BSSE-3A', 'BSSE-5B'])
        ->and($component->get('sectionsList'))->toBe(['BSSE-3A', 'BSSE-5B'])
        ->and($sections->firstWhere('name', 'BSSE-3A'))->toMatchArray(['weeklyClasses' => 2, 'activeDays' => 1, 'teacherCount' => 1])
        ->and($sections->firstWhere('name', 'BSSE-5B'))->toMatchArray(['weeklyClasses' => 2, 'activeDays' => 2, 'teacherCount' => 1]);

    $component->call('selectSection', 'bsse-5b')
        ->assertSet('display', 'section');

    expect($component->get('sectionSchedule')->pluck('name')->all())->toBe(['BSSE-5B']);

    $component->set('day', '2');
    expect($component->get('sectionSchedule')->first()['weeklyClasses'])->toBe(1);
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
        ->assertOk();
});

test('a student with a section sees only their own upcoming classes', function () {
    $this->travelTo(now()->startOfWeek()->setTime(7, 0));
    addClass($this->version, ['day' => 1, 'starts_at' => '08:00', 'ends_at' => '09:20', 'course' => 'Mine'], ['BSSE-5B']);
    addClass($this->version, ['day' => 1, 'starts_at' => '09:30', 'ends_at' => '10:50', 'course' => 'Not Mine'], ['BSSE-3A']);
    $student = createStudentUser($this->department);
    $student->student->update(['section' => 'BSSE-5B']);

    Livewire::actingAs($student)->test(StudentExplorer::class)
        ->tap(fn ($component) => expect($component->get('upcoming')->map(fn ($entry) => $entry['class']->course)->all())->toBe(['Mine'])
            ->and($component->get('showsOwnClasses'))->toBeTrue());
});

test('the hub shows the header, the term from the file name and the quick action cards', function () {
    seedTimetable($this->version);
    $this->version->update(['original_name' => 'Timetable_SE_Department_Fall-26.xlsx']);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->assertSee('SE Department Timetable')
        ->assertSee('Superior University')
        ->assertSee('Fall 2026')
        ->assertSee($this->department->name)
        ->assertSeeHtml('data-test="quick-actions"')
        ->assertSee('Room Availability')
        ->assertSee('Section Timetable')
        ->assertSeeHtml('data-test="stat-sections"')
        ->assertSee('Timetable Explorer')
        ->set('term', 'databases')->set('mode', 'subject')
        ->assertDontSeeHtml('data-test="quick-actions"')
        ->assertSee('Databases');
});

test('the teacher view shows cards with day tabs and always searches teachers', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->set('mode', 'room')
        ->set('display', 'teacher')
        ->assertSet('mode', 'teacher')
        ->assertSeeHtml('data-test="teacher-card"')
        ->assertSeeHtml('data-test="teacher-day-all"')
        ->assertSeeHtml('data-test="teacher-day-3"')
        ->assertSee('Mr. Ali Khan')
        ->set('term', 'sara')
        ->assertSee('Ms. Sara')
        ->assertDontSee('Mr. Ali Khan')
        ->set('day', '2')
        ->assertSeeHtml('data-test="teacher-day-2"')
        ->assertDontSeeHtml('data-test="teacher-day-3"')
        ->set('term', 'zzz')
        ->assertSee('No teachers found.');
});

test('the section view shows cards with the semester and the instructor column', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->set('display', 'section')
        ->assertSeeHtml('data-test="section-card"')
        ->assertSee('BSSE-5B')
        ->assertSee('Semester 5')
        ->assertSee('Instructor')
        ->set('selectedSection', 'BSSE-3A')
        ->tap(fn ($component) => expect($component->get('sectionSchedule')->pluck('name')->all())->toBe(['BSSE-3A']))
        ->set('selectedSection', 'BSSE-9Z')
        ->assertSee('No sections found.');
});

test('the faculty directory shows the busiest teachers and a click searches for them', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->tap(fn ($component) => expect($component->get('busiestTeachers')->pluck('name')->all())->toBe(['Mr. Ali Khan', 'Ms. Sara']))
        ->call('searchTeacher', 'Ms. Sara')
        ->assertSet('mode', 'teacher')
        ->assertSet('term', 'Ms. Sara')
        ->assertSet('display', 'teacher')
        ->assertSee('Databases');
});

test('choosing a room mode from the quick actions brings the hub forward', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->assertSeeHtml('data-test="quick-actions"')
        ->set('display', 'section')
        ->set('mode', 'room')
        ->assertSet('display', 'hub');
});

test('My Timetable opens the student\'s own section and the card names it', function () {
    seedTimetable($this->version);
    $student = createStudentUser($this->department);
    $student->student->update(['section' => 'BSSE-5B']);

    Livewire::actingAs($student)->test(StudentExplorer::class)
        ->assertSee('Your section: BSSE-5B')
        ->call('myTimetable')
        ->assertSet('display', 'section')
        ->assertSet('selectedSection', 'BSSE-5B')
        ->tap(fn ($component) => expect($component->get('sectionSchedule')->pluck('name')->all())->toBe(['BSSE-5B']));
});

test('My Timetable without a section just opens the section view', function (string $who) {
    seedTimetable($this->version);
    $user = $who === 'student' ? createStudentUser($this->department) : createHod($this->department);

    Livewire::actingAs($user)->test(StudentExplorer::class)
        ->assertSee('Pick your section')
        ->call('myTimetable')
        ->assertSet('display', 'section')
        ->assertSet('selectedSection', '');
})->with(['student', 'hod']);

test('the hub has no Support card', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->assertSeeHtml('data-test="quick-actions"')
        ->assertDontSee('Raise an application');
});

test('room availability lists each room with its floor, class count and free slots per day', function () {
    seedTimetable($this->version);
    TimetableClass::query()->where('room', 'Lecture Room # 22')->update(['floor' => '2nd Floor']);

    $component = Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class);
    $rooms = $component->get('roomAvailability');

    expect($rooms->pluck('name')->all())->toBe(['Lecture Room # 22', 'Lecture Room # 23', 'Lecture Room # 24'])
        ->and($component->get('roomsList'))->toBe(['Lecture Room # 22', 'Lecture Room # 23', 'Lecture Room # 24']);

    $room = $rooms->first();

    expect($room['floor'])->toBe('2nd Floor')
        ->and($room['totalClasses'])->toBe(2)
        ->and(array_keys($room['days']))->toBe([1, 2, 3])
        ->and($room['days'][1]['booked'])->toHaveCount(1)
        ->and($room['days'][1]['free'])->toBe(['9:30 AM – 10:50 AM'])
        ->and($room['days'][2]['free'])->toBe([])
        ->and($room['days'][3]['free'])->toBe(['9:30 AM – 10:50 AM']);

    $component->set('selectedRoom', 'Lecture Room # 24')->set('day', '3');
    $narrowed = $component->get('roomAvailability');

    expect($narrowed->pluck('name')->all())->toBe(['Lecture Room # 24'])
        ->and(array_keys($narrowed->first()['days']))->toBe([3]);
});

test('free slots show which rooms are free in each slot of each day', function () {
    seedTimetable($this->version);

    $component = Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class);
    $results = $component->get('freeSlotResults');

    expect($results)->toHaveCount(4)
        ->and($results->first())->toMatchArray([
            'day' => 1,
            'slot' => '08:00 - 09:20',
            'label' => '8:00 AM – 9:20 AM',
            'freeRooms' => ['Lecture Room # 23', 'Lecture Room # 24'],
            'occupiedRooms' => ['Lecture Room # 22'],
            'totalRooms' => 3,
            'freeCount' => 2,
        ])
        ->and($component->get('timeSlotsList'))->toBe([
            ['value' => '08:00-09:20', 'label' => '8:00 AM – 9:20 AM'],
            ['value' => '09:30-10:50', 'label' => '9:30 AM – 10:50 AM'],
        ]);

    $component->set('day', '1');
    expect($component->get('freeSlotResults'))->toHaveCount(2);

    $component->set('day', '')->set('selectedTime', '08:00-09:20');
    expect($component->get('freeSlotResults')->pluck('day')->all())->toBe([1, 2]);

    $component->set('selectedTime', 'not a slot')->assertSet('selectedTime', '');
});

test('the room and free slot views render and their selections behave', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->set('display', 'rooms')
        ->assertSeeHtml('data-test="room-card"')
        ->assertSee('Lecture Room # 22')
        ->assertSee('2 classes this week')
        ->assertSeeHtml('data-test="free-slot"')
        ->assertSeeHtml('data-test="booked-slot"')
        ->set('display', 'free-slots')
        ->assertSeeHtml('data-test="free-slot-card"')
        ->assertSee('2 of 3 rooms free')
        ->assertSee('8:00 AM – 9:20 AM')
        ->call('selectRoom', 'Lecture Room # 23')
        ->assertSet('display', 'rooms')
        ->assertSet('selectedRoom', 'Lecture Room # 23')
        ->call('clearRoom')
        ->assertSet('selectedRoom', '')
        ->call('selectTimeSlot', '08:00-09:20')
        ->assertSet('display', 'free-slots')
        ->assertSet('selectedTime', '08:00-09:20')
        ->call('clearTimeSlot')
        ->assertSet('selectedTime', '')
        ->call('selectTimeSlot', 'nonsense')
        ->assertSet('selectedTime', '')
        ->set('selectedRoom', 'x')
        ->set('display', 'hub')
        ->assertSet('selectedRoom', '');
});

test('the hub cards open the room and free slot views', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->assertSee('Room Availability')
        ->set('display', 'rooms')->assertSet('display', 'rooms')
        ->set('display', 'free-slots')->assertSet('display', 'free-slots');
});

test('the quick actions have no counseling button', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->assertSeeHtml('data-test="quick-actions"')
        ->assertDontSee('Counseling');
});

test('an invalid day is dropped and the search term is capped', function () {
    seedTimetable($this->version);

    Livewire::actingAs(createStudentUser($this->department))->test(StudentExplorer::class)
        ->set('day', '99')->assertSet('day', '')
        ->set('day', '2')->assertSet('day', '2')
        ->set('display', 'teacher')->assertSet('day', '')
        ->set('term', str_repeat('a', 150))->tap(fn ($component) => expect(strlen($component->get('term')))->toBe(100));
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

test('a dean gets a read-only timetable for the departments of their faculty', function () {
    $faculty = Faculty::factory()->create();
    $this->department->update(['faculty_id' => $faculty->id]);
    $dean = createDean($faculty);
    seedTimetable($this->version);

    $this->actingAs($dean)->get(route('dean.timetable.index'))
        ->assertOk()
        ->assertSee('Open weekly view')
        ->assertSee($this->department->name)
        ->assertDontSee('Upload and preview')
        ->assertDontSee('Share timetable');
    $this->actingAs($dean)->get(route('dean.timetable.show', $this->version->id))
        ->assertOk()
        ->assertDontSee('Download original');
    $this->actingAs($dean)->get(route('timetable.download', $this->version->id))->assertForbidden();

    $other = TimetableVersion::factory()->published()->create();
    $this->actingAs($dean)->get(route('dean.timetable.show', $other->id))->assertForbidden();
    $this->actingAs(createDean())->get(route('dean.timetable.show', $this->version->id))->assertForbidden();
});

test('a dean cannot upload or publish', function () {
    $faculty = Faculty::factory()->create();
    $this->department->update(['faculty_id' => $faculty->id]);
    $dean = createDean($faculty);
    $draft = TimetableVersion::factory()->create(['department_id' => $this->department->id]);

    expect($dean->can('create', TimetableVersion::class))->toBeFalse()
        ->and($dean->can('publish', $draft))->toBeFalse();
});
