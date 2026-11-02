<?php

use App\Enums\ApplicationStatus;
use App\Enums\MessageType;
use App\Livewire\Student\Applications\Index;
use App\Livewire\Student\Applications\Show;
use App\Models\ApplicationMessage;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

test('a student sees the closing message of their own closed application on the detail page and the list', function () {
    $student = createStudentUser();
    $application = createApplicationForStudent($student);
    $application->update(['status' => ApplicationStatus::Closed, 'closed_at' => now()]);
    ApplicationMessage::create([
        'application_id' => $application->id,
        'sender_id' => createAdminOfficer($student->department)->id,
        'type' => MessageType::Message,
        'body' => 'Your fee challan has been corrected.',
    ]);

    Livewire::actingAs($student)
        ->test(Show::class, ['application' => $application])
        ->assertSee('View final message')
        ->assertSee('Closing message')
        ->assertSee('Your fee challan has been corrected.')
        ->assertSee('Open full application');

    Livewire::actingAs($student)
        ->test(Index::class)
        ->assertSee('View final message')
        ->assertSee('Your fee challan has been corrected.');
});

test('the final message shows the resolution note or the rejection reason', function () {
    $student = createStudentUser();
    $resolved = createApplicationForStudent($student);
    $resolved->update(['status' => ApplicationStatus::Resolved, 'resolved_at' => now(), 'resolution_note' => 'Attendance record updated.']);
    $rejected = createApplicationForStudent($student);
    $rejected->update(['status' => ApplicationStatus::Rejected, 'rejection_reason' => 'Duplicate of an earlier request.']);

    Livewire::actingAs($student)
        ->test(Show::class, ['application' => $resolved])
        ->assertSee('Resolution note')
        ->assertSee('Attendance record updated.');

    Livewire::actingAs($student)
        ->test(Show::class, ['application' => $rejected])
        ->assertSee('Rejection reason')
        ->assertSee('Duplicate of an earlier request.');
});

test('a final application without a message says so', function () {
    $student = createStudentUser();
    $application = createApplicationForStudent($student);
    $application->update(['status' => ApplicationStatus::Closed, 'closed_at' => now()]);

    Livewire::actingAs($student)
        ->test(Show::class, ['application' => $application])
        ->assertSee('View final message')
        ->assertSee('No message was added.');
});

test('a student cannot reach the final message of another student application', function () {
    $owner = createStudentUser();
    $attacker = createStudentUser();
    $application = createApplicationForStudent($owner);
    $application->update(['status' => ApplicationStatus::Rejected, 'rejection_reason' => 'Private reason.']);

    Livewire::actingAs($attacker)
        ->test(Show::class, ['application' => $application])
        ->assertForbidden();

    Livewire::actingAs($attacker)
        ->test(Index::class)
        ->assertDontSee('Private reason.');
});

test('there is no final message button for an open application', function () {
    $student = createStudentUser();
    $application = createApplicationForStudent($student);
    $application->update(['status' => ApplicationStatus::UnderReview]);

    Livewire::actingAs($student)
        ->test(Show::class, ['application' => $application])
        ->assertDontSee('View final message');

    Livewire::actingAs($student)
        ->test(Index::class)
        ->assertDontSee('View final message');
});
