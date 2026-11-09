<?php

use App\Livewire\Admin\Announcements\Index;
use App\Livewire\Student\Timetable;
use App\Models\Announcement;
use App\Models\Department;
use App\Models\TimetableClass;
use App\Models\TimetableVersion;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

function eventFor(Department $department, array $attributes = []): Announcement
{
    return Announcement::factory()->create(array_merge([
        'department_id' => $department->id,
        'title' => 'Tech Talk',
        'event_date' => now('Asia/Karachi')->startOfWeek()->addDays(2)->toDateString(),
        'event_start_time' => '10:00:00',
        'event_end_time' => '12:00:00',
        'event_venue' => 'Main Auditorium',
    ], $attributes));
}

test('an event shows in its own week only, with the venue, next to overlapping classes', function () {
    $department = Department::factory()->create();
    $student = createTimetableStudent($department, 'BSSE', 7, 'BSSE-7B');
    $version = TimetableVersion::factory()->published()->create(['department_id' => $department->id]);
    TimetableClass::factory()->forSections(['BSSE-7B'])->create(['timetable_version_id' => $version->id, 'course' => 'Information Security', 'day' => 3]);
    eventFor($department);

    Livewire::actingAs($student)->test(Timetable::class)
        ->assertSee('Tech Talk')
        ->assertSee('Main Auditorium')
        ->assertSee('Event')
        ->assertSee('Information Security')
        ->call('nextWeek')
        ->assertDontSee('Tech Talk')
        ->call('previousWeek')
        ->call('previousWeek')
        ->assertDontSee('Tech Talk')
        ->call('thisWeek')
        ->assertSee('Tech Talk');
});

test('events of other departments, deleted or inactive announcements are not shown', function () {
    $department = Department::factory()->create();
    $student = createTimetableStudent($department, 'BSSE', 7, 'BSSE-7B');
    TimetableVersion::factory()->published()->create(['department_id' => $department->id]);
    eventFor(Department::factory()->create(), ['title' => 'Other Dept Event']);
    eventFor($department, ['title' => 'Inactive Event', 'is_active' => false]);
    eventFor($department, ['title' => 'Deleted Event'])->delete();

    Livewire::actingAs($student)->test(Timetable::class)
        ->assertDontSee('Other Dept Event')
        ->assertDontSee('Inactive Event')
        ->assertDontSee('Deleted Event');
});

test('editing an announcement updates the event and turning it off removes it', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createTimetableStudent($department, 'BSSE', 7, 'BSSE-7B');
    $version = TimetableVersion::factory()->published()->create(['department_id' => $department->id]);
    TimetableClass::factory()->forSections(['BSSE-7B'])->create(['timetable_version_id' => $version->id]);
    $announcement = eventFor($department, ['created_by' => $admin->id]);

    Livewire::actingAs($admin)->test(Index::class)
        ->call('startEdit', $announcement->ulid)
        ->set('event_venue', 'Room 12')
        ->call('save')
        ->assertHasNoErrors();

    Livewire::actingAs($student)->test(Timetable::class)->assertSee('Room 12')->assertDontSee('Main Auditorium');

    Livewire::actingAs($admin)->test(Index::class)
        ->call('startEdit', $announcement->ulid)
        ->set('is_event', false)
        ->call('save')
        ->assertHasNoErrors();

    Livewire::actingAs($student)->test(Timetable::class)->assertDontSee('Tech Talk');
});

test('creating an event announcement requires date, times and venue', function () {
    $admin = createAdminOfficer(Department::factory()->create());

    Livewire::actingAs($admin)->test(Index::class)
        ->call('startCreate')
        ->set('title', 'Seminar')
        ->set('body', 'Details')
        ->set('is_event', true)
        ->call('save')
        ->assertHasErrors(['event_date', 'event_start_time', 'event_end_time', 'event_venue'])
        ->set('event_date', '2026-12-01')
        ->set('event_start_time', '12:00')
        ->set('event_end_time', '11:00')
        ->set('event_venue', 'Hall')
        ->call('save')
        ->assertHasErrors(['event_end_time'])
        ->set('event_end_time', '13:00')
        ->call('save')
        ->assertHasNoErrors();

    expect(Announcement::where('title', 'Seminar')->firstOrFail()->event_venue)->toBe('Hall');
});

test('events show with a note when the student has no section or no timetable is published', function () {
    $department = Department::factory()->create();
    $noSection = createTimetableStudent($department, 'BSSE', 7);
    $withSection = createTimetableStudent($department, 'BSSE', 7, 'BSSE-7B');
    eventFor($department);

    Livewire::actingAs($noSection)->test(Timetable::class)
        ->assertSee('Tech Talk')
        ->assertSee('Select your section to see your classes');

    Livewire::actingAs($withSection)->test(Timetable::class)
        ->assertSee('Tech Talk')
        ->assertSee('timetable is not published yet');
});
