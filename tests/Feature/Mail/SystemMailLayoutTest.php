<?php

use App\Enums\ApplicationStatus;
use App\Enums\MessageType;
use App\Models\Department;
use App\Notifications\AdminMessageReceived;
use App\Notifications\ApplicationInfoRequested;
use App\Notifications\ApplicationStatusChanged;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    createRoles();
});

/**
 * The last email the array mailer captured.
 */
function lastSentEmail(): Email
{
    /** @var Email $email */
    $email = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

    return $email;
}

test('a student email puts the admin message above the button and links the logo by URL', function () {
    $department = Department::factory()->create();
    $student = createStudentUser($department);
    $application = createApplicationInDepartment($department, $student);
    $application->update(['application_no' => 'SE-2026-000124', 'subject' => 'Fee instalment request']);

    $student->notify(new AdminMessageReceived($application, "Please bring your fee slip.\nThe office is open till 3 PM."));

    $email = lastSentEmail();
    $html = (string) $email->getHtmlBody();

    expect($email->getAttachments())->toBeEmpty()->and($html)->toContain('src="'.asset('images/superior-logo-white.png').'"');

    expect($html)->toContain('Message from the Admin Office:', 'Please bring your fee slip.<br>The office is open till 3 PM.')
        ->and(strpos($html, 'Message from the Admin Office:'))->toBeLessThan(strpos($html, 'View Application'))
        ->and(strpos($html, $application->application_no))->toBeLessThan(strpos($html, 'Fee instalment request'))
        ->and($html)->toContain('Superior University — Software Engineering Department');
});

test('an info request shows the request text in the highlighted box', function () {
    $department = Department::factory()->create();
    $student = createStudentUser($department);
    $application = createApplicationInDepartment($department, $student);

    $student->notify(new ApplicationInfoRequested($application, MessageType::DocumentRequest, 'Upload your CNIC copy.'));

    expect((string) lastSentEmail()->getHtmlBody())
        ->toContain('Message from the Admin Office:', 'Upload your CNIC copy.');
});

test('student-supplied text in a system email is escaped', function () {
    $department = Department::factory()->create();
    $student = createStudentUser($department);
    $application = createApplicationInDepartment($department, $student);
    $application->update(['subject' => '<script>alert(1)</script>']);

    $student->notify(new AdminMessageReceived($application, '<b>bold</b>'));

    expect((string) lastSentEmail()->getHtmlBody())
        ->not->toContain('<script>alert(1)</script>', '<b>bold</b>')
        ->toContain('&lt;b&gt;bold&lt;/b&gt;');
});

test('a student email greets by the properly capitalised first name and shows a coloured status badge', function () {
    $department = Department::factory()->create();
    $student = createStudentUser($department);
    $student->update(['name' => 'maryam MASOOD']);
    $application = createApplicationInDepartment($department, $student);
    $application->update(['application_no' => 'SE-2026-000007']);

    $student->notify(new ApplicationStatusChanged($application, ApplicationStatus::UnderReview));

    $email = lastSentEmail();
    $html = (string) $email->getHtmlBody();

    expect($email->getSubject())->toBe('Application SE-2026-000007 — Under Review')
        ->and($html)->toContain('Maryam, your application')
        ->and($html)->toContain('SE-2026-000007')
        ->and($html)->toContain('has been updated to:')
        ->and($html)->toContain('background-color: #FEF3C7')
        ->and($html)->toContain('background-color: #4A2C42')
        ->and($html)->toContain('background-color: #374151')
        ->and($html)->not->toContain('maryam MASOOD')
        ->and($email->getFrom()[0]->getName())->toBe('Superior University SE');
});

test('each status gets its own badge colour', function (ApplicationStatus $status, string $background) {
    $department = Department::factory()->create();
    $student = createStudentUser($department);
    $application = createApplicationInDepartment($department, $student);

    $student->notify(new ApplicationStatusChanged($application, $status));

    expect((string) lastSentEmail()->getHtmlBody())->toContain('background-color: '.$background);
})->with([
    'resolved is green' => [ApplicationStatus::Resolved, '#DCFCE7'],
    'rejected is red' => [ApplicationStatus::Rejected, '#FEE2E2'],
    'closed is gray' => [ApplicationStatus::Closed, '#F3F4F6'],
]);
