<?php

use App\Livewire\Admin\Announcements\Index as AnnouncementsIndex;
use App\Livewire\Admin\Applications\Show as AdminApplicationShow;
use App\Livewire\Student\Applications\Create as StudentApplicationCreate;
use App\Livewire\Support\Create as SupportCreate;
use App\Models\Announcement;
use App\Models\Application;
use App\Models\ApplicationCategory;
use App\Models\ApplicationMessage;
use App\Models\Department;
use App\Models\SupportRequest;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    Storage::fake('local');
});

test('repeating the same application submit creates only one application', function () {
    $student = createStudentUser();
    $category = ApplicationCategory::factory()->create(['department_id' => $student->department_id, 'is_active' => true]);

    $component = Livewire::actingAs($student)
        ->test(StudentApplicationCreate::class)
        ->set('category_id', (string) $category->id)
        ->set('subject', 'Wrong fee challan')
        ->set('body', 'The amount does not match.');

    $token = $component->get('submitToken');
    $component->call('submit')->assertHasNoErrors();

    $component->set('submitToken', $token)
        ->set('category_id', (string) $category->id)
        ->set('subject', 'Wrong fee challan')
        ->set('body', 'The amount does not match.')
        ->call('submit');

    expect(Application::query()->where('student_id', $student->student->id)->count())->toBe(1);
});

test('repeating the same admin message sends it only once, while a new message still goes out', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = createApplicationInDepartment($department, createStudentUser($department));

    $component = Livewire::actingAs($admin)
        ->test(AdminApplicationShow::class, ['application' => $application])
        ->set('message_body', 'Please bring your challan.');

    $token = $component->get('submitToken');
    $component->call('sendMessage');

    $component->set('submitToken', $token)
        ->set('message_body', 'Please bring your challan.')
        ->call('sendMessage');

    expect(ApplicationMessage::query()->where('application_id', $application->id)->count())->toBe(1);

    $component->set('message_body', 'A second, different message.')->call('sendMessage');

    expect(ApplicationMessage::query()->where('application_id', $application->id)->count())->toBe(2);
});

test('a repeated resolve is ignored instead of failing', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = createApplicationInDepartment($department, createStudentUser($department));

    $component = Livewire::actingAs($admin)
        ->test(AdminApplicationShow::class, ['application' => $application])
        ->set('resolution_note', 'Fixed with the accounts office.');

    $token = $component->get('submitToken');
    $component->call('resolve')->assertHasNoErrors();

    $component->set('submitToken', $token)
        ->set('resolution_note', 'Fixed with the accounts office.')
        ->call('resolve')
        ->assertOk();
});

test('a failed validation does not use up the submit token', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = createApplicationInDepartment($department, createStudentUser($department));

    $component = Livewire::actingAs($admin)
        ->test(AdminApplicationShow::class, ['application' => $application])
        ->set('message_body', '')
        ->call('sendMessage')
        ->assertHasErrors('message_body');

    $component->set('message_body', 'Now with text.')->call('sendMessage')->assertHasNoErrors();

    expect(ApplicationMessage::query()->where('application_id', $application->id)->count())->toBe(1);
});

test('repeating the same announcement save creates only one announcement', function () {
    $admin = createAdminOfficer(Department::factory()->create());

    $component = Livewire::actingAs($admin)
        ->test(AnnouncementsIndex::class)
        ->call('startCreate')
        ->set('title', 'Fee deadline')
        ->set('body', 'Pay before Friday.');

    $token = $component->get('submitToken');
    $component->call('save')->assertHasNoErrors();

    $component->call('startCreate')
        ->set('submitToken', $token)
        ->set('title', 'Fee deadline')
        ->set('body', 'Pay before Friday.')
        ->call('save');

    expect(Announcement::query()->where('title', 'Fee deadline')->count())->toBe(1);
});

test('repeating the same support request creates only one request', function () {
    $reporter = createAdminOfficer(Department::factory()->create());

    $component = Livewire::actingAs($reporter)
        ->test(SupportCreate::class)
        ->set('subject', 'Cannot sign in')
        ->set('message', 'My password is rejected.');

    $token = $component->get('submitToken');
    $component->call('save')->assertHasNoErrors();

    $component->set('submitToken', $token)
        ->set('subject', 'Cannot sign in')
        ->set('message', 'My password is rejected.')
        ->call('save');

    expect(SupportRequest::query()->where('reporter_id', $reporter->id)->count())->toBe(1);
});
