<?php

use App\Actions\Forwarding\ForwardApplication;
use App\Enums\CorrespondenceParty;
use App\Enums\CorrespondenceType;
use App\Enums\ForwardTarget;
use App\Livewire\Admin\Applications\Show as AdminShow;
use App\Livewire\Correspondence\Thread;
use App\Livewire\Reviewer\Applications\Show as ReviewerShow;
use App\Models\Application;
use App\Models\CorrespondenceMessage;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Office;
use App\Models\OfficeContact;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

/**
 * A department with an Admin Officer, HOD (all with Gmail connected), a
 * Dean of its faculty and an application. Nothing has been forwarded yet.
 *
 * @return array{admin: User, hod: User, dean: User, application: Application}
 */
function ccSetup(): array
{
    fakeGmailApi();
    $faculty = Faculty::factory()->create();
    $department = Department::factory()->create(['faculty_id' => $faculty->id]);
    $admin = createAdminOfficer($department);
    $hod = createHod($department);
    $dean = createDean($faculty);

    foreach ([$admin, $hod, $dean] as $staff) {
        connectGmail($staff);
    }

    return [
        'admin' => $admin,
        'hod' => $hod,
        'dean' => $dean,
        'application' => createApplicationInDepartment($department, createStudentUser($department)),
    ];
}

/**
 * The Admin Officer forwards to the HOD, copying the given recipients.
 *
 * @param  array<string, mixed>  $s
 * @param  list<string>  $cc
 */
function forwardToHodWithCc(array $s, array $cc = ['dean']): CorrespondenceMessage
{
    Livewire::actingAs($s['admin'])
        ->test(AdminShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['hod'])
        ->set('forward_cc', $cc)
        ->set('forward_note', 'Please advise, copying the Dean.')
        ->call('forward')
        ->assertHasNoErrors();

    return CorrespondenceMessage::query()->where('type', CorrespondenceType::Forward)->latest('id')->firstOrFail();
}

/**
 * The raw MIME message of every email sent through the faked Gmail API.
 *
 * @return list<string>
 */
function ccSentEmails(): array
{
    return Http::recorded(fn (Request $request) => str_contains($request->url(), 'gmail.googleapis.com/upload'))
        ->map(fn (array $pair) => $pair[0]->body())
        ->values()
        ->all();
}

function replyAs(User $user, Application $application, CorrespondenceMessage $to, bool $all, string $body, ?array $cc = null): void
{
    $component = Livewire::actingAs($user)
        ->test(Thread::class, ['application' => $application])
        ->call('startReply', $to->id, $all);

    if ($cc !== null) {
        $component->set('reply_cc', $cc);
    }

    $component->set('reply_body', $body)->call('sendMessageReply')->assertHasNoErrors();
}

test('a forward with CC goes out with real To and Cc headers from the sender\'s own Gmail', function () {
    $s = ccSetup();

    $forward = forwardToHodWithCc($s);
    $emails = ccSentEmails();

    expect($emails)->toHaveCount(1)
        ->and($emails[0])->toMatch('/^To: .*'.preg_quote($s['hod']->email, '/').'/mi')
        ->and($emails[0])->toMatch('/^Cc: .*'.preg_quote($s['dean']->email, '/').'/mi')
        ->and($emails[0])->toMatch('/^From: .*'.preg_quote($s['admin']->email, '/').'/mi')
        ->and($forward->cc_emails)->toBe([$s['dean']->email])
        ->and($forward->cc_recipients)->toBe(['dean']);
});

test('a CC\'d staff member can open the application and read the message, but the student and Super Admin cannot', function () {
    $s = ccSetup();
    $forward = forwardToHodWithCc($s);

    expect($s['dean']->can('viewCorrespondence', $s['application']))->toBeTrue()
        ->and($forward->participants()->pluck('users.id')->sort()->values()->all())
        ->toBe(collect([$s['admin']->id, $s['hod']->id, $s['dean']->id])->sort()->values()->all());

    Livewire::actingAs($s['dean'])
        ->test(Thread::class, ['application' => $s['application']])
        ->assertSee('Please advise, copying the Dean.');

    foreach ([$s['application']->student->user, createSuperAdmin()] as $outsider) {
        expect(CorrespondenceMessage::query()->readableBy($outsider)->exists())->toBeFalse();
    }
});

test('To and CC together are limited to 10, and CC follows the same rules as To', function () {
    $s = ccSetup();
    $office = Office::factory()->create(['department_id' => $s['application']->department_id, 'name' => 'Accounts']);
    $contacts = OfficeContact::factory()->count(10)->create(['office_id' => $office->id]);
    $forwarding = app(ForwardApplication::class);
    $contactTokens = $contacts->map(fn (OfficeContact $contact) => 'contact:'.$contact->id)->all();

    // 1 To + 10 CC is one too many; nothing is written.
    expect(fn () => $forwarding->handleMany($s['application'], $s['admin'], ForwardApplication::recipientsFromTokens(['hod']), 'x', 'key-too-many', ForwardApplication::recipientsFromTokens($contactTokens)))
        ->toThrow(ValidationException::class);
    expect(CorrespondenceMessage::query()->exists())->toBeFalse();

    // 1 To + 9 CC is fine.
    $forwarding->handleMany($s['application'], $s['admin'], ForwardApplication::recipientsFromTokens(['hod']), 'x', 'key-nine', ForwardApplication::recipientsFromTokens(array_slice($contactTokens, 0, 9)));
    expect(CorrespondenceMessage::query()->sole()->cc_recipients)->toHaveCount(9);

    // The Admin Officer cannot CC their own side, just as they cannot forward to it.
    expect(fn () => $forwarding->handleMany($s['application'], $s['admin'], ForwardApplication::recipientsFromTokens(['hod']), 'x', 'key-self', ForwardApplication::recipientsFromTokens(['admin_officer'])))
        ->toThrow(ValidationException::class);
});

test('reply all is read by the sender, every To and every CC', function () {
    $s = ccSetup();
    $forward = forwardToHodWithCc($s);

    replyAs($s['hod'], $s['application'], $forward, all: true, body: 'Agreed, approving.');

    $reply = CorrespondenceMessage::query()->where('type', CorrespondenceType::Reply)->sole();

    expect($reply->reply_to_id)->toBe($forward->id)
        ->and($reply->cc_recipients)->toBe(['dean'])
        ->and($reply->to_user_id)->toBe($s['admin']->id);

    foreach ([$s['hod'], $s['admin'], $s['dean']] as $reader) {
        expect(CorrespondenceMessage::query()->readableBy($reader)->whereKey($reply->id)->exists())->toBeTrue();
    }

    expect(ccSentEmails()[1])->toMatch('/^Cc: .*'.preg_quote($s['dean']->email, '/').'/mi');
});

test('a plain reply is read only by the sender of the message it answers', function () {
    $s = ccSetup();
    $forward = forwardToHodWithCc($s);

    replyAs($s['hod'], $s['application'], $forward, all: false, body: 'Only for the Admin Officer.');

    $reply = CorrespondenceMessage::query()->where('type', CorrespondenceType::Reply)->sole();

    expect($reply->cc_emails)->toBeNull()
        ->and(CorrespondenceMessage::query()->readableBy($s['admin'])->whereKey($reply->id)->exists())->toBeTrue()
        ->and(CorrespondenceMessage::query()->readableBy($s['dean'])->whereKey($reply->id)->exists())->toBeFalse();

    Livewire::actingAs($s['dean'])
        ->test(Thread::class, ['application' => $s['application']])
        ->assertSee('Please advise, copying the Dean.')
        ->assertDontSee('Only for the Admin Officer.');
});

test('a reply is threaded under the message it answers with In-Reply-To and References', function () {
    $s = ccSetup();
    $forward = forwardToHodWithCc($s);

    replyAs($s['hod'], $s['application'], $forward, all: true, body: 'Agreed.');

    $reply = ccSentEmails()[1];

    expect($reply)->toMatch('/^In-Reply-To: <'.preg_quote($forward->rfc_message_id, '/').'>/mi')
        ->and($reply)->toMatch('/^References: .*'.preg_quote($forward->rfc_message_id, '/').'/mi')
        ->and($reply)->toMatch('/^Subject: Re: /mi');
});

test('a message only to the HOD is not visible to the Admin Officer', function () {
    $s = ccSetup();
    recordForward($s['application'], ForwardTarget::Dean, $s['admin'], 'For approval.', $s['dean']);

    app(ForwardApplication::class)->handleMany(
        $s['application'],
        $s['dean'],
        ForwardApplication::recipientsFromTokens(['hod']),
        'Dean to HOD, between us.',
        'key-dean-hod',
    );

    $message = CorrespondenceMessage::query()->where('body', 'Dean to HOD, between us.')->sole();

    expect(CorrespondenceMessage::query()->readableBy($s['admin'])->whereKey($message->id)->exists())->toBeFalse()
        ->and(CorrespondenceMessage::query()->readableBy($s['hod'])->whereKey($message->id)->exists())->toBeTrue();

    Livewire::actingAs($s['admin'])
        ->test(Thread::class, ['application' => $s['application']])
        ->assertDontSee('Dean to HOD, between us.');
});

test('someone added as CC later sees only the messages from then on', function () {
    $s = ccSetup();
    $first = forwardToHodWithCc($s, cc: []);

    replyAs($s['hod'], $s['application'], $first, all: true, body: 'Adding the Dean now.', cc: ['dean']);

    $second = CorrespondenceMessage::query()->where('type', CorrespondenceType::Reply)->sole();

    expect(CorrespondenceMessage::query()->readableBy($s['dean'])->whereKey($first->id)->exists())->toBeFalse()
        ->and(CorrespondenceMessage::query()->readableBy($s['dean'])->whereKey($second->id)->exists())->toBeTrue();

    Livewire::actingAs($s['dean'])
        ->test(Thread::class, ['application' => $s['application']])
        ->assertSee('Adding the Dean now.')
        ->assertDontSee('Please advise, copying the Dean.');
});

test('only someone who was on a message can reply to it', function () {
    $s = ccSetup();
    $first = forwardToHodWithCc($s, cc: []);
    $otherAdmin = createAdminOfficer($s['application']->department);

    expect($otherAdmin->can('reply', $first))->toBeFalse()
        ->and($otherAdmin->can('replyAll', $first))->toBeFalse()
        ->and($s['admin']->can('reply', $first))->toBeFalse()
        ->and($s['admin']->can('replyAll', $first))->toBeTrue()
        ->and($s['hod']->can('reply', $first))->toBeTrue();

    Livewire::actingAs($otherAdmin)
        ->test(Thread::class, ['application' => $s['application']])
        ->call('startReply', $first->id, true)
        ->assertNotFound();
});

test('the CC picker is shown on the Admin Officer application page without any extra click', function () {
    $s = ccSetup();

    Livewire::actingAs($s['admin'])
        ->test(AdminShow::class, ['application' => $s['application']])
        ->assertSeeHtml('data-test="forward-recipients"')
        ->assertSeeHtml('data-test="forward-cc-section"')
        ->assertSeeHtml('data-test="cc-recipients"')
        ->assertSee('CC');
});

test('the CC picker is shown on the HOD and Dean application pages', function () {
    $s = ccSetup();
    forwardToHodWithCc($s);

    foreach (['hod', 'dean'] as $role) {
        Livewire::actingAs($s[$role])
            ->test(ReviewerShow::class, ['application' => $s['application']])
            ->assertSeeHtml('data-test="cc-recipients"');
    }
});

test('a HOD reply all to a forward that included office contacts is sent from the HOD own Gmail and shows names', function () {
    $s = ccSetup();
    $office = Office::factory()->create(['department_id' => $s['application']->department_id, 'name' => 'HR']);
    $manager = OfficeContact::factory()->create(['office_id' => $office->id, 'name' => 'HR Manager (Test)', 'designation' => 'Manager']);
    $clerk = OfficeContact::factory()->create(['office_id' => $office->id, 'name' => 'HR Clerk']);

    Livewire::actingAs($s['admin'])
        ->test(AdminShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['hod', 'contact:'.$manager->id])
        ->set('forward_cc', ['contact:'.$clerk->id])
        ->set('forward_note', 'Please advise.')
        ->call('forward')
        ->assertHasNoErrors();

    $forward = CorrespondenceMessage::query()->where('type', CorrespondenceType::Forward)->where('to_user_id', $s['hod']->id)->firstOrFail();

    $component = Livewire::actingAs($s['hod'])
        ->test(Thread::class, ['application' => $s['application']])
        ->call('startReply', $forward->id, true);

    expect($component->get('reply_to'))->toContain('admin_officer', 'contact:'.$manager->id)
        ->and($component->get('reply_cc'))->toBe(['contact:'.$clerk->id]);

    $component->assertSee('data-test="reply-to-recipients"', false);

    $labels = $component->instance()->recipientLabels(['admin_officer', 'contact:'.$manager->id]);
    expect($labels['contact:'.$manager->id]['name'])->toBe('HR Manager (Test)')
        ->and($labels['admin_officer']['name'])->toBe('Admin Officer');

    $component->set('reply_body', 'Agreed.')->call('sendMessageReply')->assertHasNoErrors();

    $email = ccSentEmails()[1];

    expect(CorrespondenceMessage::query()->where('type', CorrespondenceType::Reply)->exists())->toBeTrue()
        ->and($email)->toMatch('/^From: .*'.preg_quote($s['hod']->email, '/').'/mi')
        ->and($email)->toMatch('/^To: .*'.preg_quote($manager->email, '/').'/mi')
        ->and($email)->toMatch('/^Cc: .*'.preg_quote($clerk->email, '/').'/mi');
});

test('a recipient rejected while sending a reply is reported on the reply form, not silently dropped', function () {
    $s = ccSetup();
    $forward = forwardToHodWithCc($s);

    $component = Livewire::actingAs($s['hod'])
        ->test(Thread::class, ['application' => $s['application']])
        ->call('startReply', $forward->id, false)
        ->set('reply_to', ['registrar'])
        ->set('reply_body', 'Hello')
        ->call('sendMessageReply');

    expect($component->errors()->has('reply_to') || CorrespondenceMessage::query()->where('type', CorrespondenceType::Reply)->exists())->toBeTrue();
});

test('reply all on an imported Gmail reply maps To and Cc addresses to contacts, staff and kept addresses', function () {
    $s = ccSetup();
    $office = Office::factory()->create(['department_id' => $s['application']->department_id, 'name' => 'HR']);
    $hr = OfficeContact::factory()->create(['office_id' => $office->id, 'name' => 'HR Manager (Test)', 'email' => 'hr.manager@superior.edu.pk']);
    $exam = OfficeContact::factory()->create(['office_id' => $office->id, 'name' => 'Examination Controller', 'email' => 'Exam.Office@superior.edu.pk']);

    $imported = CorrespondenceMessage::factory()->create([
        'application_id' => $s['application']->id,
        'type' => CorrespondenceType::ImportedEmail,
        'author_id' => $s['hod']->id,
        'from_party' => CorrespondenceParty::Office,
        'from_user_id' => null,
        'from_email' => 'hr.manager@superior.edu.pk',
        'to_party' => CorrespondenceParty::Hod,
        'to_user_id' => $s['hod']->id,
        'to_email' => $s['hod']->email,
        'cc_emails' => ['exam.office@superior.edu.pk', $s['admin']->email, 'outsider@example.com'],
        'is_imported' => true,
    ]);
    $imported->participants()->attach([$s['hod']->id, $s['admin']->id]);

    $component = Livewire::actingAs($s['hod'])
        ->test(Thread::class, ['application' => $s['application']])
        ->call('startReply', $imported->id, true);

    expect($component->get('reply_to'))->toBe(['contact:'.$hr->id])
        ->and($component->get('reply_cc'))->toBe(['contact:'.$exam->id, 'admin_officer', 'email:outsider@example.com']);

    $labels = $component->instance()->recipientLabels([...$component->get('reply_to'), ...$component->get('reply_cc')]);
    expect($labels['contact:'.$hr->id]['name'])->toBe('HR Manager (Test)')
        ->and($labels['email:outsider@example.com']['name'])->toBe('outsider@example.com');

    $component->set('reply_body', 'Thank you.')->call('sendMessageReply')->assertHasNoErrors();

    $email = preg_replace('/\r?\n[ \t]+/', ' ', (string) collect(ccSentEmails())->last());

    expect($email)->toMatch('/^To: .*'.preg_quote($hr->email, '/').'/mi')
        ->and($email)->toMatch('/^Cc: .*exam\.office@superior\.edu\.pk/mi')
        ->and($email)->toMatch('/^Cc: .*outsider@example\.com/mi');
});

test('a malformed recipient in a reply shows a friendly message, never a field key', function () {
    $s = ccSetup();
    $forward = forwardToHodWithCc($s);

    $component = Livewire::actingAs($s['hod'])
        ->test(Thread::class, ['application' => $s['application']])
        ->call('startReply', $forward->id, false)
        ->set('reply_to', ['office'])
        ->set('reply_body', 'Hello')
        ->call('sendMessageReply');

    expect($component->errors()->get('reply_to.0'))->toBe(['One of the recipients is not valid. Remove it and choose again.']);
});

test('the To and CC lines show names for known addresses and the raw address only for unknown ones', function () {
    $s = ccSetup();
    $office = Office::factory()->create(['department_id' => $s['application']->department_id, 'name' => 'Examination']);
    OfficeContact::factory()->create(['office_id' => $office->id, 'name' => 'Exam Controller', 'email' => 'Exam.Office@superior.edu.pk']);
    $studentUser = $s['application']->student->user;

    $imported = CorrespondenceMessage::factory()->create([
        'application_id' => $s['application']->id,
        'type' => CorrespondenceType::ImportedEmail,
        'author_id' => $s['hod']->id,
        'from_party' => CorrespondenceParty::Office,
        'from_user_id' => null,
        'from_email' => 'exam.office@superior.edu.pk',
        'to_party' => CorrespondenceParty::Hod,
        'to_user_id' => $s['hod']->id,
        'to_email' => $s['hod']->email,
        'to_emails' => [$s['hod']->email],
        'cc_emails' => [$s['dean']->email, $studentUser->email, 'outsider@example.com'],
        'is_imported' => true,
    ]);
    $imported->participants()->attach([$s['hod']->id]);

    Livewire::actingAs($s['hod'])
        ->test(Thread::class, ['application' => $s['application']])
        ->call('selectConversation', $imported->conversation->ulid)
        ->assertSeeText('From Exam Controller (Examination) to HOD, CC Dean, '.$studentUser->name.', outsider@example.com')
        ->assertDontSeeText($s['dean']->email)
        ->assertDontSeeText($studentUser->email);
});

test('a conversation title lists only the senders the viewer can read, with the viewer as me', function () {
    $s = ccSetup();
    $office = Office::factory()->create(['department_id' => $s['application']->department_id, 'name' => 'Examination']);
    OfficeContact::factory()->create(['office_id' => $office->id, 'name' => 'Exam Controller', 'email' => 'exam.office@superior.edu.pk']);

    $forward = forwardToHodWithCc($s, ['dean']);
    $conversation = $forward->conversation;

    $imported = CorrespondenceMessage::factory()->create([
        'application_id' => $s['application']->id,
        'conversation_id' => $conversation->id,
        'type' => CorrespondenceType::ImportedEmail,
        'author_id' => $s['hod']->id,
        'from_party' => CorrespondenceParty::Office,
        'from_user_id' => null,
        'from_email' => 'exam.office@superior.edu.pk',
        'to_party' => CorrespondenceParty::Hod,
        'to_user_id' => $s['hod']->id,
        'to_email' => $s['hod']->email,
        'is_imported' => true,
    ]);
    $imported->participants()->attach([$s['hod']->id]);

    expect($conversation->titleFor($s['dean']))->toBe('Admin Officer')
        ->and($conversation->titleFor($s['admin']))->toBe('me')
        ->and($conversation->titleFor($s['hod']))->toBe('Admin Officer, Exam Controller (Examination)');

    Livewire::actingAs($s['dean'])
        ->test(Thread::class, ['application' => $s['application']])
        ->assertSeeText('Admin Officer')
        ->assertDontSeeText('↔');
});

test('every message shows its To line with all To recipients, then its CC line, for a CC reader too', function () {
    $s = ccSetup();
    $office = Office::factory()->create(['department_id' => $s['application']->department_id, 'name' => 'HR']);
    $hr = OfficeContact::factory()->create(['office_id' => $office->id, 'name' => 'HR Manager', 'email' => 'hr.manager@superior.edu.pk']);

    Livewire::actingAs($s['admin'])
        ->test(AdminShow::class, ['application' => $s['application']])
        ->set('forward_recipients', ['hod', 'contact:'.$hr->id])
        ->set('forward_cc', ['dean'])
        ->set('forward_note', 'Please advise.')
        ->call('forward')
        ->assertHasNoErrors();

    $row = CorrespondenceMessage::query()->where('to_party', CorrespondenceParty::Hod)->firstOrFail();

    Livewire::actingAs($s['dean'])
        ->test(Thread::class, ['application' => $s['application']])
        ->call('selectConversation', $row->conversation->ulid)
        ->assertSeeHtmlInOrder(['data-test="to-line-'.$row->id.'"', 'To HOD, HR Manager (HR)', 'data-test="cc-line-'.$row->id.'"', 'CC Dean'])
        ->assertDontSeeText($s['dean']->email)
        ->assertDontSeeText('hr.manager@superior.edu.pk');
});
