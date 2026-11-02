<?php

use App\Enums\CorrespondenceEmailStatus;
use App\Livewire\Admin\Applications\Show as AdminShow;
use App\Models\CorrespondenceMessage;
use App\Models\Department;
use App\Models\Office;
use App\Models\OfficeContact;
use App\Notifications\ApplicationClosed;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

test('a forward email is not sent and is marked failed when MAIL_ALWAYS_TO is empty outside production', function () {
    fakeGmailApi();
    config(['mail.require_always_to' => true, 'mail.always_to' => '']);
    Log::spy();
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    connectGmail($admin);
    createHod($department);
    $application = createApplicationInDepartment($department, createStudentUser($department));

    Livewire::actingAs($admin)
        ->test(AdminShow::class, ['application' => $application])
        ->set('forward_recipients', ['hod'])
        ->set('forward_note', 'Please review.')
        ->call('forward')
        ->assertHasNoErrors();

    $forward = CorrespondenceMessage::query()->sole();
    expect($forward->email_status)->toBe(CorrespondenceEmailStatus::Failed)
        ->and($forward->email_error)->toContain('MAIL_ALWAYS_TO');
    Http::assertNothingSent();
    Log::shouldHaveReceived('warning')->atLeast()->once();
});

test('a notification email is cancelled when MAIL_ALWAYS_TO is empty outside production', function () {
    config(['mail.require_always_to' => true, 'mail.always_to' => '']);
    $department = Department::factory()->create();
    $student = createStudentUser($department);
    $application = createApplicationInDepartment($department, $student);

    $student->notify(new ApplicationClosed($application));

    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(0);
});

test('mail is allowed when MAIL_ALWAYS_TO is set', function () {
    config(['mail.require_always_to' => true, 'mail.always_to' => 'catch-all@superior.edu.pk']);
    $department = Department::factory()->create();
    $student = createStudentUser($department);
    $application = createApplicationInDepartment($department, $student);

    $student->notify(new ApplicationClosed($application));

    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
});

test('a demo office contact can never be chosen as a forward recipient', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $application = createApplicationInDepartment($department, createStudentUser($department));
    $office = Office::factory()->create(['department_id' => $department->id, 'available_to_hod' => true]);
    $contact = OfficeContact::factory()->create(['office_id' => $office->id, 'designation' => 'HR Manager [demo]']);

    Livewire::actingAs($admin)
        ->test(AdminShow::class, ['application' => $application])
        ->set('forward_recipients', ['contact:'.$contact->id])
        ->set('forward_note', 'Please confirm.')
        ->call('forward')
        ->assertHasErrors('forward_recipients')
        ->assertSee('demo contact');

    expect(CorrespondenceMessage::query()->count())->toBe(0);
});
