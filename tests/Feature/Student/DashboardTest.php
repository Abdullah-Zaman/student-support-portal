<?php

use App\Enums\MessageType;
use App\Models\Announcement;
use App\Models\ApplicationMessage;

beforeEach(function () {
    createRoles();
});

test('the dashboard shows the readable batch label, not the raw code', function () {
    $student = createStudentUser();
    $student->student->update(['batch' => 'F22', 'registration_no' => 'SU92-BSSEM-F22-900']);

    $response = $this->actingAs($student)->get(route('student.dashboard'));

    $response->assertOk()->assertSee('Fall 2022');

    // The raw batch code must not appear on its own, outside the registration number.
    $withoutRegistrationNo = str_replace('SU92-BSSEM-F22-900', '', $response->getContent());
    expect($withoutRegistrationNo)->not->toContain('F22');
});

test('the dashboard shows the latest 3 visible announcements for the department, newest first', function () {
    $student = createStudentUser();

    Announcement::factory()->create([
        'department_id' => $student->department_id,
        'title' => 'Oldest visible',
        'is_active' => true,
        'publish_at' => now()->subDays(5),
    ]);
    Announcement::factory()->create([
        'department_id' => $student->department_id,
        'title' => 'Newest visible',
        'is_active' => true,
        'publish_at' => now()->subDay(),
    ]);
    Announcement::factory()->create([
        'department_id' => $student->department_id,
        'title' => 'Hidden draft',
        'is_active' => false,
    ]);

    $response = $this->actingAs($student)->get(route('student.dashboard'));

    $response->assertOk()
        ->assertSeeInOrder(['Newest visible', 'Oldest visible'])
        ->assertDontSee('Hidden draft');
});

test('the dashboard highlights an open request with a link to respond', function () {
    $student = createStudentUser();
    $application = createApplicationForStudent($student);
    ApplicationMessage::create([
        'application_id' => $application->id,
        'sender_id' => createAdminOfficer($student->department)->id,
        'type' => MessageType::DocumentRequest,
        'body' => 'Please upload your fee challan.',
    ]);

    $this->actingAs($student)->get(route('student.dashboard'))
        ->assertOk()
        ->assertSee('Needs your response')
        ->assertSee($application->application_no)
        ->assertSee('Please upload your fee challan.')
        ->assertSee('Respond now')
        ->assertSee(route('student.applications.show', $application), false)
        ->assertSee('1 request waiting for your response');
});

test('the needs-response box is hidden when nothing is waiting or the request is answered', function () {
    $student = createStudentUser();
    $application = createApplicationForStudent($student);
    ApplicationMessage::create([
        'application_id' => $application->id,
        'sender_id' => createAdminOfficer($student->department)->id,
        'type' => MessageType::InfoRequest,
        'body' => 'Already answered request.',
        'responded_at' => now(),
    ]);

    $this->actingAs($student)->get(route('student.dashboard'))
        ->assertOk()
        ->assertDontSee('Respond now')
        ->assertDontSee('Already answered request.')
        ->assertSee('Nothing is waiting for your response');
});

test('the needs-response box never shows another student\'s request', function () {
    $student = createStudentUser();
    $other = createStudentUser();
    ApplicationMessage::create([
        'application_id' => createApplicationForStudent($other)->id,
        'sender_id' => createAdminOfficer($student->department)->id,
        'type' => MessageType::InfoRequest,
        'body' => 'Private request for someone else.',
    ]);

    $this->actingAs($student)->get(route('student.dashboard'))
        ->assertOk()
        ->assertDontSee('Private request for someone else.');
});

test('the greeting supporting line uses a proper middle dot separator', function () {
    $student = createStudentUser();
    $student->student->update(['current_semester' => 8, 'section' => 'BSSE-8A']);

    $content = $this->actingAs($student)->get(route('student.dashboard'))->assertOk()->getContent();

    expect($content)
        ->toContain('Student · Semester 8 · Section BSSE-8A')
        ->toContain('Nothing is waiting for your response')
        ->not->toContain("\u{FFFD}");
});
