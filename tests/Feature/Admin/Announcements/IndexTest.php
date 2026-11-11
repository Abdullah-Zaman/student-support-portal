<?php

use App\Livewire\Admin\Announcements\Index;
use App\Livewire\Reviewer\Dashboard as ReviewerDashboard;
use App\Models\Announcement;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Scopes\AdminDepartmentScope;
use App\Notifications\AnnouncementPublished;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    createRoles();
    Storage::fake('local');
});

test('an admin officer can create an announcement for their own department', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('startCreate')
        ->set('title', 'Scholarship applications open')
        ->set('body', "Apply before 20 October.\nLate submissions will not be accepted.")
        ->call('save')
        ->assertHasNoErrors();

    $announcement = Announcement::query()->where('title', 'Scholarship applications open')->firstOrFail();
    expect($announcement->department_id)->toBe($department->id);
    expect($announcement->created_by)->toBe($admin->id);
    expect($announcement->is_active)->toBeTrue();
});

test('creating and editing an announcement with files stores them and keeps the original attachment name', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);

    $image = UploadedFile::fake()->image('poster.jpg');
    $attachment = UploadedFile::fake()->create('form.pdf', 200, 'application/pdf');

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('startCreate')
        ->set('title', 'Event poster')
        ->set('body', 'Join us for the tech talk.')
        ->set('image', $image)
        ->set('attachment', $attachment)
        ->call('save')
        ->assertHasNoErrors();

    $announcement = Announcement::query()->where('title', 'Event poster')->firstOrFail();
    expect($announcement->image_path)->not->toBeNull();
    expect($announcement->attachment_path)->not->toBeNull();
    expect($announcement->attachment_original_name)->toBe('form.pdf');
    Storage::disk('local')->assertExists($announcement->image_path);
    Storage::disk('local')->assertExists($announcement->attachment_path);
});

test('a super admin is view only and sees deleted and edited labels', function () {
    $department = Department::factory()->create();
    $author = createHod($department);
    $edited = Announcement::factory()->create(['department_id' => $department->id, 'created_by' => $author->id, 'title' => 'Edited one', 'edited_at' => now()]);
    $gone = Announcement::factory()->create(['department_id' => $department->id, 'created_by' => $author->id, 'title' => 'Removed one']);

    Livewire::actingAs($author)->test(Index::class)->call('delete', $gone->ulid)->assertHasNoErrors();

    Livewire::actingAs($author)->test(Index::class)->assertSee('Edited one')->assertDontSee('Removed one');
    Livewire::actingAs(createSuperAdmin())->test(Index::class)
        ->assertSee('Edited one')->assertSee('Edited')->assertSee('Removed one')
        ->assertSee('Deleted by '.$author->name)
        ->call('startCreate')->assertForbidden();
});

test('a deleted announcement is hidden from students', function () {
    $department = Department::factory()->create();
    $student = createStudentUser($department);
    $announcement = Announcement::factory()->create(['department_id' => $department->id, 'requires_acknowledgement' => true]);
    $announcement->delete();

    expect(Announcement::nextPendingFor($student))->toBeNull();
    expect(Announcement::query()->visibleToStudents()->count())->toBe(0);
});

test('an admin officer cannot edit an announcement from another department', function () {
    $departmentA = Department::factory()->create();
    $departmentB = Department::factory()->create();
    $admin = createAdminOfficer($departmentA);
    $announcement = Announcement::factory()->create(['department_id' => $departmentB->id]);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('startEdit', $announcement->ulid)
        ->assertForbidden();
});

test('toggling active status flips it and is logged in the activity log', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $announcement = Announcement::factory()->create(['department_id' => $department->id, 'created_by' => $admin->id, 'is_active' => true]);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('toggleActive', $announcement->ulid)
        ->assertHasNoErrors();

    expect($announcement->refresh()->is_active)->toBeFalse();

    $activity = Activity::query()
        ->where('subject_type', $announcement->getMorphClass())
        ->where('subject_id', $announcement->id)
        ->latest('id')
        ->first();

    expect($activity)->not->toBeNull();
    expect($activity->attribute_changes->get('attributes')['is_active'] ?? null)->toBeFalse();
});

test('the expiry date must be after the publish date', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('startCreate')
        ->set('title', 'Bad dates')
        ->set('body', 'Body text.')
        ->set('publish_at', '2026-10-20T09:00')
        ->set('expires_at', '2026-10-10T09:00')
        ->call('save')
        ->assertHasErrors(['expires_at' => 'after']);
});

test('title and body are required and length-limited', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('startCreate')
        ->set('title', '')
        ->set('body', '')
        ->call('save')
        ->assertHasErrors(['title' => 'required', 'body' => 'required']);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('startCreate')
        ->set('title', str_repeat('a', 151))
        ->set('body', str_repeat('a', 2001))
        ->call('save')
        ->assertHasErrors(['title' => 'max', 'body' => 'max']);
});

test('the image and attachment are restricted by type and size', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);

    $badImage = UploadedFile::fake()->create('poster.gif', 100, 'image/gif');
    $oversizedAttachment = UploadedFile::fake()->create('form.pdf', 6000, 'application/pdf');

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('startCreate')
        ->set('title', 'Bad files')
        ->set('body', 'Body text.')
        ->set('image', $badImage)
        ->set('attachment', $oversizedAttachment)
        ->call('save')
        ->assertHasErrors(['image' => 'mimes', 'attachment' => 'max']);
});

test('the admin list shows the correct status label for each state', function () {
    expect(Announcement::factory()->make(['is_active' => false])->statusLabel())->toBe('Inactive');
    expect(Announcement::factory()->make(['is_active' => true, 'publish_at' => now()->addDay()])->statusLabel())->toBe('Scheduled');
    expect(Announcement::factory()->make(['is_active' => true, 'publish_at' => now()->subDay(), 'expires_at' => now()->subHour()])->statusLabel())->toBe('Expired');
    expect(Announcement::factory()->make(['is_active' => true, 'publish_at' => now()->subDay(), 'expires_at' => null])->statusLabel())->toBe('Live');
});

test('posting an announcement to students with profiles does not lazy load', function () {
    Notification::fake();
    Model::preventLazyLoading();
    $department = Department::factory()->create();
    $students = collect(range(1, 3))->map(fn () => createStudentUser($department));

    Livewire::actingAs(createHod($department))
        ->test(Index::class)
        ->call('startCreate')
        ->set('title', 'Fee deadline')
        ->set('body', 'Pay before Friday.')
        ->call('save')
        ->assertHasNoErrors();

    foreach ($students as $student) {
        Notification::assertSentToTimes($student, AnnouncementPublished::class, 1);
    }
});

test('creating an announcement sends students of the department a bell notification with the department as sender', function () {
    Notification::fake();
    $department = Department::factory()->create(['name' => 'Software Engineering']);
    $hod = createHod($department);
    $student = createStudentUser($department);
    $otherStudent = createStudentUser();

    Livewire::actingAs($hod)
        ->test(Index::class)
        ->call('startCreate')
        ->set('title', 'Mid-term break')
        ->set('body', 'Classes resume on Monday.')
        ->call('save')
        ->assertHasNoErrors();

    Notification::assertSentTo($student, AnnouncementPublished::class, function (AnnouncementPublished $notification, array $channels) use ($student, $hod) {
        $message = $notification->toArray($student)['message'];

        return in_array('database', $channels, true)
            && str_contains($message, 'Software Engineering Department')
            && ! str_contains($message, $hod->name);
    });
    Notification::assertNotSentTo($otherStudent, AnnouncementPublished::class);
});

test('an announcement notifies students through the bell only and never by email', function () {
    $department = Department::factory()->create();
    $student = createStudentUser($department);
    $announcement = Announcement::factory()->create(['department_id' => $department->id]);

    expect((new AnnouncementPublished($announcement))->via($student))->toBe(['database']);

    Notification::fake();
    Livewire::actingAs(createHod($department))
        ->test(Index::class)
        ->call('startCreate')
        ->set('title', 'No email please')
        ->set('body', 'Bell only.')
        ->call('save')
        ->assertHasNoErrors();

    Notification::assertSentTo($student, AnnouncementPublished::class, fn (AnnouncementPublished $n, array $channels) => $channels === ['database']);
});

test('a staff member can delete their own announcement but not a colleague one', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $hod = createHod($department);
    $mine = Announcement::factory()->create(['department_id' => $department->id, 'created_by' => $hod->id]);
    $theirs = Announcement::factory()->create(['department_id' => $department->id, 'created_by' => $admin->id]);

    Livewire::actingAs($hod)->test(Index::class)->call('delete', $theirs->ulid)->assertForbidden();
    Livewire::actingAs($hod)->test(Index::class)->call('startEdit', $theirs->ulid)->assertForbidden();
    Livewire::actingAs($hod)->test(Index::class)->call('delete', $mine->ulid)->assertHasNoErrors();

    expect(Announcement::withoutGlobalScope(AdminDepartmentScope::class)->find($mine->id))->toBeNull();
    expect(Announcement::withTrashed()->withoutGlobalScope(AdminDepartmentScope::class)->find($mine->id)->deleted_by)->toBe($hod->id);
    expect(Announcement::withoutGlobalScope(AdminDepartmentScope::class)->find($theirs->id))->not->toBeNull();
});

test('a dean posts to a department of their own faculty only and sees the shared list', function () {
    Notification::fake();
    $faculty = Faculty::factory()->create();
    $inside = Department::factory()->create(['faculty_id' => $faculty->id]);
    $outside = Department::factory()->create();
    $dean = createDean($faculty);
    Announcement::factory()->create(['department_id' => $inside->id, 'created_by' => createHod($inside)->id, 'title' => 'From the HOD']);
    Announcement::factory()->create(['department_id' => $outside->id, 'title' => 'Elsewhere']);

    Livewire::actingAs($dean)->test(Index::class)
        ->assertSee('From the HOD')
        ->assertDontSee('Elsewhere')
        ->call('startCreate')
        ->set('title', 'Dean notice')->set('body', 'Hello')
        ->set('department_id', (string) $outside->id)
        ->call('save')->assertHasErrors('department_id')
        ->set('department_id', (string) $inside->id)
        ->call('save')->assertHasNoErrors();

    expect(Announcement::query()->where('title', 'Dean notice')->value('department_id'))->toBe($inside->id);
});

test('the hod and dean dashboards show the latest three announcements', function () {
    $faculty = Faculty::factory()->create();
    $department = Department::factory()->create(['faculty_id' => $faculty->id]);
    $hod = createHod($department);

    foreach (['Alpha', 'Bravo', 'Charlie', 'Delta'] as $i => $title) {
        Announcement::factory()->create(['department_id' => $department->id, 'created_by' => $hod->id, 'title' => $title, 'created_at' => now()->addMinutes($i)]);
    }

    Livewire::actingAs($hod)->test(ReviewerDashboard::class)
        ->assertSee('Latest announcements')->assertSee('Delta')->assertSee('Bravo')->assertDontSee('Alpha');
    Livewire::actingAs(createDean($faculty))->test(ReviewerDashboard::class)->assertSee('Delta');
});

test('the admin and super admin dashboards show the latest three announcements, the super admin only active ones', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $hod = createHod($department);

    foreach (['Alpha', 'Bravo', 'Charlie', 'Delta'] as $i => $title) {
        Announcement::factory()->create(['department_id' => $department->id, 'created_by' => $hod->id, 'title' => $title, 'created_at' => now()->addMinutes($i)]);
    }
    Announcement::factory()->create(['department_id' => $department->id, 'created_by' => $hod->id, 'title' => 'Hidden draft', 'is_active' => false, 'created_at' => now()->addHour()]);

    $this->actingAs($admin)->get(route('admin.dashboard'))
        ->assertSee('Latest announcements')->assertSee('Delta')->assertSee($hod->name)->assertSee('HOD')->assertDontSee('Alpha');

    $this->actingAs(createSuperAdmin())->get(route('super-admin.dashboard'))
        ->assertSee('Latest announcements')->assertSee('Delta')->assertDontSee('Hidden draft');
});

test('an announcement opens in a read-only detail view from a dashboard link', function () {
    $department = Department::factory()->create();
    $hod = createHod($department);
    $announcement = Announcement::factory()->create(['department_id' => $department->id, 'created_by' => $hod->id, 'title' => 'Detail title', 'body' => 'Full message body text']);

    Livewire::withQueryParams(['open' => $announcement->ulid])
        ->actingAs(createAdminOfficer($department))
        ->test(Index::class)
        ->assertSet('detail_id', $announcement->ulid)
        ->assertSee('Full message body text')
        ->assertSee($hod->name);

    $this->actingAs(createAdminOfficer($department))->get(route('admin.dashboard'))
        ->assertSee('Full message body text')
        ->assertSee('?open='.$announcement->ulid, false);

    Livewire::withQueryParams(['open' => $announcement->ulid])
        ->actingAs(createHod())
        ->test(Index::class)
        ->assertForbidden();
});
