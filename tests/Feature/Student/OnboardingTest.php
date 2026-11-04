<?php

use App\Actions\Verification\ReviewVerification;
use App\Enums\VerificationMethod;
use App\Enums\VerificationStatus;
use App\Jobs\CheckIdCard;
use App\Livewire\Student\Onboarding;
use App\Models\Department;
use App\Models\StudentVerification;
use App\Models\TimetableClass;
use App\Models\TimetableVersion;
use App\Models\User;
use App\Notifications\StudentCardNeedsReview;
use App\Support\OnboardingRequirements;
use App\Support\Verification\CardMatcher;
use App\Support\Verification\CardTextReader;
use App\Support\Verification\CardVerifier;
use App\Support\Verification\TesseractCardTextReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    Storage::fake('local');
    enableOnboarding();
});

function uploadCardAs(User $user, ?UploadedFile $file = null): Testable
{
    return Livewire::actingAs($user)
        ->test(Onboarding::class)
        ->set('card', $file ?? UploadedFile::fake()->image('card.jpg', 800, 500));
}

test('a student with unmet requirements is sent to the onboarding page and nowhere else', function () {
    $student = onboardingStudent();

    $this->actingAs($student)->get(route('student.dashboard'))->assertRedirect(route('student.onboarding'));
    $this->actingAs($student)->get(route('student.applications.index'))->assertRedirect(route('student.onboarding'));
    $this->actingAs($student)->get(route('security.edit'))->assertRedirect(route('student.onboarding'));
    $this->actingAs($student)->get(route('student.onboarding'))->assertOk()->assertSee('Finish setting up your account');
});

test('a student can still log out while onboarding is pending', function () {
    $student = onboardingStudent();

    $this->actingAs($student)->post(route('logout'))->assertRedirect();

    $this->assertGuest();
});

test('the student reaches the portal once every requirement is met', function () {
    $student = onboardingStudent();
    StudentVerification::factory()->create(['student_id' => $student->student->id, 'status' => VerificationStatus::Approved]);
    completeOtherSteps($student);

    $this->actingAs($student)->get(route('student.dashboard'))->assertOk();
    $this->actingAs($student)->get(route('student.onboarding'))->assertRedirect(route('student.dashboard'));
});

test('a student who passed out is never sent to onboarding', function () {
    $student = onboardingStudent();
    $student->student->update(['is_alumni' => true]);

    expect(OnboardingRequirements::pendingFor($student->refresh()))->toBe([]);
    $this->actingAs($student)->get(route('student.dashboard'))->assertOk();
});

test('staff are not affected by the onboarding gate', function () {
    $this->actingAs(createAdminOfficer())->get(route('admin.dashboard'))->assertOk();
});

test('the section must be one of the semester\'s sections in the published timetable', function () {
    $student = onboardingStudent();
    StudentVerification::factory()->create(['student_id' => $student->student->id, 'status' => VerificationStatus::Approved]);
    completeOtherSteps($student);

    $version = TimetableVersion::factory()->published()->create(['department_id' => $student->department_id]);
    $semester = $student->student->current_semester;
    $code = $student->student->program->code;
    TimetableClass::factory()->forSections(["{$code}-{$semester}A", "{$code}-{$semester}B"])->create(['timetable_version_id' => $version->id]);

    $this->actingAs($student)->get(route('student.dashboard'))->assertRedirect(route('student.onboarding'));

    Livewire::actingAs($student)->test(Onboarding::class)
        ->set('section', 'NOPE-1A')
        ->call('saveSection')
        ->assertHasErrors(['section']);

    Livewire::actingAs($student)->test(Onboarding::class)
        ->set('section', "{$code}-{$semester}B")
        ->call('saveSection')
        ->assertHasNoErrors()
        ->assertRedirect(route('student.dashboard'));

    expect($student->student->refresh()->section)->toBe("{$code}-{$semester}B");
    $this->actingAs($student)->get(route('student.dashboard'))->assertOk();
});

test('a card whose name and registration number match is approved and the image is deleted', function () {
    $student = onboardingStudent();
    completeOtherSteps($student);
    fakeCardReader(cardText());

    uploadCardAs($student)->assertHasNoErrors()->assertRedirect(route('student.dashboard'));

    $verification = StudentVerification::query()->sole();
    expect($verification->status)->toBe(VerificationStatus::Approved)
        ->and($verification->method)->toBe(VerificationMethod::Automatic)
        ->and($verification->name_matched)->toBeTrue()
        ->and($verification->roll_matched)->toBeTrue()
        ->and($verification->extracted_registration_no)->toBe('SU92BSSEMF22171')
        ->and($verification->card_path)->toBeNull();

    expect(Storage::disk('local')->allFiles('id-cards'))->toBe([]);
});

test('a registration number that does not match is rejected with a clear message and the student can try again', function () {
    $student = onboardingStudent();
    fakeCardReader(cardText(registrationNo: 'SU92-BSSEM-F22-999'));

    uploadCardAs($student)->assertSee('The registration number on the card does not match the one in your account.');

    $verification = StudentVerification::query()->sole();
    expect($verification->status)->toBe(VerificationStatus::Rejected)
        ->and($verification->roll_matched)->toBeFalse()
        ->and($verification->name_matched)->toBeTrue()
        ->and($verification->attempts)->toBe(1)
        ->and($verification->rejection_reason)->toBe('The registration number on the card does not match the one in your account.');

    fakeCardReader(cardText());
    uploadCardAs($student)->assertHasNoErrors();

    expect($verification->refresh()->status)->toBe(VerificationStatus::Approved);
});

test('a name that does not match is rejected with its own message', function () {
    $student = onboardingStudent();
    fakeCardReader(cardText(name: 'Bilal Ahmed Qureshi'));

    uploadCardAs($student)->assertSee('The name on the card does not match the name in your account.');

    expect(StudentVerification::query()->sole())
        ->status->toBe(VerificationStatus::Rejected)
        ->name_matched->toBeFalse()
        ->roll_matched->toBeTrue();
});

test('an unreadable card is turned down with a reason on the first two attempts', function () {
    $student = onboardingStudent();
    fakeCardReader(null);

    uploadCardAs($student)->assertSee('We could not read your card.')->assertSee('You have 2 attempts left.');

    $verification = StudentVerification::query()->sole();
    expect($verification->status)->toBe(VerificationStatus::Rejected)->and($verification->attempts)->toBe(1);

    uploadCardAs($student)->assertSee('You have 1 attempt left.');

    expect($verification->refresh()->status)->toBe(VerificationStatus::Rejected)->and($verification->attempts)->toBe(2);
});

test('attempts add up across uploads and the third failed check sends the card to staff and blocks uploads', function () {
    $student = onboardingStudent();
    fakeCardReader(cardText(registrationNo: 'SU92-BSSEM-F22-999'));

    uploadCardAs($student);
    uploadCardAs($student);
    uploadCardAs($student)
        ->assertSee('Your card could not be verified. Please contact your Admin Office.')
        ->assertDontSeeHtml('data-test="card-input"');

    $verification = StudentVerification::query()->sole();
    expect($verification->status)->toBe(VerificationStatus::NeedsReview)
        ->and($verification->attempts)->toBe(3)
        ->and($verification->acceptsUpload())->toBeFalse();

    fakeCardReader(cardText());
    uploadCardAs($student)->assertHasErrors(['card']);

    expect($verification->refresh()->status)->toBe(VerificationStatus::NeedsReview)->and($verification->attempts)->toBe(3);
});

test('a card that matches on the third attempt is still approved', function () {
    $student = onboardingStudent();
    fakeCardReader(null);
    uploadCardAs($student);
    uploadCardAs($student);

    fakeCardReader(cardText());
    uploadCardAs($student)->assertHasNoErrors();

    $verification = StudentVerification::query()->sole();
    expect($verification->status)->toBe(VerificationStatus::Approved)->and($verification->attempts)->toBe(3);
});

test('after staff reject a blocked card the student gets three new attempts', function () {
    $student = onboardingStudent();
    $verification = StudentVerification::factory()->needsReview()->create([
        'student_id' => $student->student->id,
        'attempts' => 3,
    ]);
    $admin = createAdminOfficer(Department::query()->findOrFail($student->department_id));
    Notification::fake();

    app(ReviewVerification::class)->reject($verification, $admin, 'The photo is too blurry.');

    $verification->refresh();
    expect($verification->status)->toBe(VerificationStatus::Rejected)
        ->and($verification->attempts)->toBe(0)
        ->and($verification->acceptsUpload())->toBeTrue();

    fakeCardReader(null);
    uploadCardAs($student);
    uploadCardAs($student);

    expect($verification->refresh()->status)->toBe(VerificationStatus::Rejected)->and($verification->attempts)->toBe(2);
});

test('a new upload replaces the previous card file', function () {
    $student = onboardingStudent();
    Storage::disk('local')->put('id-cards/old.jpg', 'old-bytes');
    $verification = StudentVerification::factory()->rejected()->create([
        'student_id' => $student->student->id,
        'card_path' => 'id-cards/old.jpg',
    ]);

    fakeCardReader(cardText(registrationNo: 'SU92-BSSEM-F22-999'));
    uploadCardAs($student)->assertHasNoErrors();

    expect($verification->refresh()->attempts)->toBe(2)
        ->and(Storage::disk('local')->exists('id-cards/old.jpg'))->toBeFalse()
        ->and(Storage::disk('local')->allFiles('id-cards'))->toHaveCount(1);
});

test('an approved card cannot be uploaded again', function () {
    $student = onboardingStudent();
    StudentVerification::factory()->create(['student_id' => $student->student->id, 'status' => VerificationStatus::Approved]);

    expect(StudentVerification::query()->sole()->acceptsUpload())->toBeFalse();
});

test('the registration number check tolerates the common OCR swaps O/0, I/1, S/5 and B/8 and nothing else', function () {
    $matcher = new CardMatcher;
    $expected = 'SU92-BSSEM-F22-171';

    expect($matcher->match('SU92-BSSEM-F22-I7I
Ayesha Khan', 'Ayesha Khan', $expected)->rollMatched)->toBeTrue()
        ->and($matcher->match('5U92-B55EM-F22-171', 'Ayesha Khan', $expected)->rollMatched)->toBeTrue()
        ->and($matcher->match('SU92-8SSEM-F22-171', 'Ayesha Khan', $expected)->rollMatched)->toBeTrue()
        ->and($matcher->match('SU92-BSSEM-F22-1O1', 'Ayesha Khan', 'SU92-BSSEM-F22-101')->rollMatched)->toBeTrue()
        ->and($matcher->match('SU92-BSSEM-F22-172', 'Ayesha Khan', $expected)->rollMatched)->toBeFalse()
        ->and($matcher->match('SU92-BSSEM-F22-', 'Ayesha Khan', $expected)->rollMatched)->toBeFalse()
        ->and($matcher->match('SU92-BSSEM-F22-
SU92-BSSEM-F22-171', 'Ayesha Khan', $expected)->rollMatched)->toBeTrue();
});

test('replacing a rejected card deletes the previous file', function () {
    $student = onboardingStudent();
    fakeCardReader(cardText(registrationNo: 'SU92-BSSEM-F22-999'));

    uploadCardAs($student);
    $first = StudentVerification::query()->sole()->card_path;
    expect(Storage::disk('local')->exists($first))->toBeTrue();

    uploadCardAs($student);
    $second = StudentVerification::query()->sole()->card_path;

    expect($second)->not->toBe($first)
        ->and(Storage::disk('local')->exists($first))->toBeFalse()
        ->and(Storage::disk('local')->exists($second))->toBeTrue()
        ->and(Storage::disk('local')->allFiles('id-cards'))->toHaveCount(1);
});

test('only a real JPG, PNG or WebP under 5 MB is accepted, and uploads are rate limited', function () {
    $student = onboardingStudent();
    fakeCardReader(cardText());

    uploadCardAs($student, UploadedFile::fake()->create('card.pdf', 100, 'application/pdf'))->assertHasErrors(['card']);
    uploadCardAs($student, UploadedFile::fake()->create('card.jpg', 100, 'text/plain'))->assertHasErrors(['card']);
    uploadCardAs($student, UploadedFile::fake()->image('big.jpg')->size(6000))->assertHasErrors(['card']);

    expect(StudentVerification::query()->count())->toBe(0);

    RateLimiter::clear('id-card-upload:'.$student->id);
    for ($attempt = 0; $attempt < 10; $attempt++) {
        RateLimiter::hit('id-card-upload:'.$student->id, 3600);
    }

    uploadCardAs($student)->assertHasErrors(['card']);
    expect(StudentVerification::query()->count())->toBe(0);
});

test('without the Tesseract program the card is reported unreadable and nothing crashes', function () {
    config(['students.tesseract_path' => '/no/such/tesseract-binary']);
    $path = tempnam(sys_get_temp_dir(), 'card').'.png';
    imagepng(imagecreatetruecolor(60, 40), $path);

    expect(app(TesseractCardTextReader::class)->read($path))->toBeNull();

    @unlink($path);
});

test('the card matcher ignores case, spaces and punctuation in the name but is exact on the registration number', function () {
    $matcher = new CardMatcher;

    $match = $matcher->match("student card\nAYESHA   KHAN.\nsu92 - bssem - f22 - 171", 'Ayesha Khan', 'SU92-BSSEM-F22-171');
    expect($match->nameMatched)->toBeTrue()->and($match->rollMatched)->toBeTrue();

    $close = $matcher->match("Ayesha Khann\nSU92-BSSEM-F22-171", 'Ayesha Khan', 'SU92-BSSEM-F22-171');
    expect($close->nameMatched)->toBeTrue();

    $wrongRoll = $matcher->match("Ayesha Khan\nSU92-BSSEM-F22-172", 'Ayesha Khan', 'SU92-BSSEM-F22-171');
    expect($wrongRoll->rollMatched)->toBeFalse()->and($wrongRoll->extractedRegistrationNo)->toBe('SU92BSSEMF22172');

    $wrongName = $matcher->match("Zainab Ali\nSU92-BSSEM-F22-171", 'Ayesha Khan', 'SU92-BSSEM-F22-171');
    expect($wrongName->nameMatched)->toBeFalse();
});

test('a student can only upload a card for themselves', function () {
    $other = onboardingStudent();

    expect(Gate::forUser(createStudentUser())->allows('submitVerification', $other->student))->toBeFalse()
        ->and(Gate::forUser(createAdminOfficer($other->department))->allows('submitVerification', $other->student))->toBeFalse()
        ->and(Gate::forUser($other)->allows('submitVerification', $other->student))->toBeTrue();
});

test('the card image is only served to the student, their department Admin Officer and the Super Admin', function () {
    $student = onboardingStudent();
    Storage::disk('local')->put('id-cards/card.jpg', 'jpeg-bytes');
    $verification = StudentVerification::factory()->needsReview('id-cards/card.jpg')->create(['student_id' => $student->student->id]);
    $route = route('verifications.card.show', $verification);

    $this->actingAs($student)->get($route)->assertOk();
    $this->actingAs(createAdminOfficer(Department::query()->findOrFail($student->department_id)))->get($route)->assertOk();
    $this->actingAs(createSuperAdmin())->get($route)->assertOk();

    $this->actingAs(createStudentUser())->get($route)->assertForbidden();
    $this->actingAs(createAdminOfficer())->get($route)->assertForbidden();
    $this->actingAs(createHod($student->department))->get($route)->assertForbidden();
});

test('a guest cannot open a card image', function () {
    $verification = StudentVerification::factory()->create();

    $this->get(route('verifications.card.show', $verification))->assertRedirect(route('login'));
});

test('uploading a card saves it, shows "checking" and queues a job that sets the final status', function () {
    Queue::fake();
    $student = onboardingStudent();
    completeOtherSteps($student);
    fakeCardReader(cardText());

    uploadCardAs($student)->assertHasNoErrors()->assertSee('Checking your card...')->assertSeeHtml('wire:poll.3s="refreshStatus"');

    $verification = StudentVerification::query()->sole();
    expect($verification->status)->toBe(VerificationStatus::Checking)
        ->and(Storage::disk('local')->exists($verification->card_path))->toBeTrue();
    Queue::assertPushed(CheckIdCard::class, fn (CheckIdCard $job) => $job->verificationId === $verification->id);

    // A second upload is refused while the first is being checked.
    Livewire::actingAs($student)->test(Onboarding::class)
        ->set('card', UploadedFile::fake()->image('again.jpg'))
        ->assertHasErrors(['card']);

    (new CheckIdCard($verification->id))->handle(app(CardVerifier::class));

    expect($verification->refresh()->status)->toBe(VerificationStatus::Approved)->and($verification->card_path)->toBeNull();

    Livewire::actingAs($student)->test(Onboarding::class)->assertRedirect(route('student.dashboard'));
});

test('the job records failed checks as rejected until the third attempt, which needs review', function () {
    Queue::fake();
    $student = onboardingStudent();

    fakeCardReader(cardText(registrationNo: 'SU92-BSSEM-F22-999'));
    uploadCardAs($student);
    $verification = StudentVerification::query()->sole();
    (new CheckIdCard($verification->id))->handle(app(CardVerifier::class));
    expect($verification->refresh()->status)->toBe(VerificationStatus::Rejected);

    fakeCardReader(null);
    uploadCardAs($student);
    (new CheckIdCard($verification->id))->handle(app(CardVerifier::class));
    expect($verification->refresh()->status)->toBe(VerificationStatus::Rejected);

    uploadCardAs($student);
    (new CheckIdCard($verification->id))->handle(app(CardVerifier::class));
    expect($verification->refresh()->status)->toBe(VerificationStatus::NeedsReview);
});

test('a job that dies leaves the card with staff instead of checking forever', function () {
    $verification = StudentVerification::factory()->create(['status' => VerificationStatus::Checking]);

    (new CheckIdCard($verification->id))->failed(new RuntimeException('worker crashed'));

    expect($verification->refresh()->status)->toBe(VerificationStatus::NeedsReview);
});

test('the reader is told to stop as soon as both name and registration number match', function () {
    Queue::fake();
    $student = onboardingStudent();
    $reader = new class implements CardTextReader
    {
        public array $answers = [];

        public function read(string $absolutePath, ?Closure $isEnough = null): ?string
        {
            $this->answers = [
                'wrong number' => $isEnough(cardText(registrationNo: 'SU92-BSSEM-F22-999')),
                'wrong name' => $isEnough(cardText(name: 'Somebody Else Entirely')),
                'both match' => $isEnough(cardText()),
            ];

            return cardText();
        }
    };
    app()->instance(CardTextReader::class, $reader);

    uploadCardAs($student);
    (new CheckIdCard(StudentVerification::query()->sole()->id))->handle(app(CardVerifier::class));

    expect($reader->answers)->toBe(['wrong number' => false, 'wrong name' => false, 'both match' => true]);
});

test('a card stuck in checking for several minutes can be uploaded again', function () {
    $verification = StudentVerification::factory()->create(['status' => VerificationStatus::Checking]);

    expect($verification->acceptsUpload())->toBeFalse();

    $this->travel(6)->minutes();

    expect($verification->acceptsUpload())->toBeTrue();
});

test('admin officers of the student\'s department are notified when a card goes to review', function () {
    Queue::fake();
    Notification::fake();
    $student = onboardingStudent();
    $admin = createAdminOfficer(Department::query()->findOrFail($student->department_id));
    $otherAdmin = createAdminOfficer(Department::factory()->create());

    fakeCardReader(null);
    uploadCardAs($student);
    $verification = StudentVerification::query()->sole();
    (new CheckIdCard($verification->id))->handle(app(CardVerifier::class));
    uploadCardAs($student);
    (new CheckIdCard($verification->id))->handle(app(CardVerifier::class));
    Notification::assertNothingSent();

    uploadCardAs($student);
    (new CheckIdCard($verification->id))->handle(app(CardVerifier::class));

    Notification::assertSentTo($admin, StudentCardNeedsReview::class, function (StudentCardNeedsReview $notification) use ($admin, $student) {
        $data = $notification->toArray($admin);

        return $data['message'] === $student->name.' needs ID card verification'
            && $data['url'] === route('admin.verifications.index', ['status' => 'needs_review']);
    });
    Notification::assertNotSentTo($otherAdmin, StudentCardNeedsReview::class);
});

test('a job that dies also notifies the department\'s admin officers', function () {
    Notification::fake();
    $student = onboardingStudent();
    $admin = createAdminOfficer(Department::query()->findOrFail($student->department_id));
    $verification = StudentVerification::factory()->create(['student_id' => $student->student->id, 'status' => VerificationStatus::Checking]);

    (new CheckIdCard($verification->id))->failed(new RuntimeException('worker crashed'));

    Notification::assertSentTo($admin, StudentCardNeedsReview::class);
});

test('the card is checked as soon as it is uploaded, without a button', function () {
    Queue::fake();

    uploadCardAs(onboardingStudent())->assertDontSee('Check my card')->assertDontSeeHtml('data-test="upload-card-button"');

    expect(StudentVerification::query()->sole()->status)->toBe(VerificationStatus::Checking);
    Queue::assertPushed(CheckIdCard::class);
});
