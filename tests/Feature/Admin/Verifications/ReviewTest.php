<?php

use App\Enums\VerificationMethod;
use App\Enums\VerificationStatus;
use App\Livewire\Admin\Students\Show;
use App\Livewire\Admin\Verifications\Index;
use App\Models\Department;
use App\Models\StudentVerification;
use App\Models\User;
use App\Notifications\StudentVerificationReviewed;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    createRoles();
    Storage::fake('local');
    Notification::fake();
});

/**
 * @return array{0: User, 1: StudentVerification}
 */
function studentWithCardToReview(Department $department, string $status = 'needs_review'): array
{
    $student = createStudentUser($department);
    Storage::disk('local')->put("id-cards/{$student->id}.jpg", 'jpeg-bytes');

    $verification = StudentVerification::factory()->create([
        'student_id' => $student->student->id,
        'status' => VerificationStatus::from($status),
        'card_path' => "id-cards/{$student->id}.jpg",
        'extracted_name' => 'Someone Else',
        'extracted_registration_no' => 'SU92BSSEMF22999',
    ]);

    return [$student, $verification];
}

test('the review page lists needs-review and rejected cards of the admin officer\'s department only', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    [$mine] = studentWithCardToReview($department);
    [$rejected] = studentWithCardToReview($department, 'rejected');
    [$approved] = studentWithCardToReview($department, 'approved');
    [$other] = studentWithCardToReview(Department::factory()->create());

    Livewire::actingAs($admin)->test(Index::class)
        ->assertSee($mine->name)
        ->assertSee($rejected->name)
        ->assertDontSee($approved->student->registration_no)
        ->assertDontSee($other->student->registration_no)
        ->assertSee('SU92BSSEMF22999');

    Livewire::actingAs(createSuperAdmin())->test(Index::class)
        ->assertSee($mine->student->registration_no)
        ->assertSee($other->student->registration_no);
});

test('students and other roles cannot open the review page', function () {
    $this->actingAs(createStudentUser())->get(route('admin.verifications.index'))->assertForbidden();
    $this->actingAs(createHod())->get(route('admin.verifications.index'))->assertForbidden();
    $this->actingAs(createAdminOfficer())->get(route('admin.verifications.index'))->assertOk();
    $this->actingAs(createSuperAdmin())->get(route('super-admin.verifications.index'))->assertOk();
});

test('approving a card verifies the student, deletes the image, logs it and notifies the student', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    [$student, $verification] = studentWithCardToReview($department);

    Livewire::actingAs($admin)->test(Index::class)
        ->call('startVerificationAction', 'approve', $student->student->ulid)
        ->call('confirmVerificationAction')
        ->assertHasNoErrors();

    $verification->refresh();
    expect($verification->status)->toBe(VerificationStatus::Approved)
        ->and($verification->method)->toBe(VerificationMethod::Manual)
        ->and($verification->reviewed_by)->toBe($admin->id)
        ->and($verification->card_path)->toBeNull();
    expect(Storage::disk('local')->allFiles('id-cards'))->toBe([]);

    Notification::assertSentTo($student, StudentVerificationReviewed::class, fn ($n) => $n->outcome === 'approved');
    expect(Activity::query()->where('description', 'id card approved')->where('causer_id', $admin->id)->exists())->toBeTrue();
});

test('rejecting needs a reason, shows it to the student and lets them upload again', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    [$student, $verification] = studentWithCardToReview($department);

    Livewire::actingAs($admin)->test(Index::class)
        ->call('startVerificationAction', 'reject', $student->student->ulid)
        ->call('confirmVerificationAction')
        ->assertHasErrors(['verificationReason']);

    expect($verification->refresh()->status)->toBe(VerificationStatus::NeedsReview);

    Livewire::actingAs($admin)->test(Index::class)
        ->call('startVerificationAction', 'reject', $student->student->ulid)
        ->set('verificationReason', 'The photo is too blurry.')
        ->call('confirmVerificationAction')
        ->assertHasNoErrors();

    $verification->refresh();
    expect($verification->status)->toBe(VerificationStatus::Rejected)
        ->and($verification->rejection_reason)->toBe('The photo is too blurry.')
        ->and($verification->acceptsUpload())->toBeTrue();

    Notification::assertSentTo($student, StudentVerificationReviewed::class, fn ($n) => $n->outcome === 'rejected' && $n->reason === 'The photo is too blurry.');
});

test('staff can verify a student without a card, with a reason', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $profile = $student->student;

    Livewire::actingAs($admin)->test(Show::class, ['student' => $profile])
        ->call('startVerificationAction', 'without_card', $profile->ulid)
        ->call('confirmVerificationAction')
        ->assertHasErrors(['verificationReason']);

    Livewire::actingAs($admin)->test(Show::class, ['student' => $profile])
        ->call('startVerificationAction', 'without_card', $profile->ulid)
        ->set('verificationReason', 'Card lost; identity checked in person.')
        ->call('confirmVerificationAction')
        ->assertHasNoErrors();

    $verification = StudentVerification::query()->sole();
    expect($verification->status)->toBe(VerificationStatus::Approved)
        ->and($verification->method)->toBe(VerificationMethod::ManualWithoutCard)
        ->and($verification->review_note)->toBe('Card lost; identity checked in person.');

    Notification::assertSentTo($student, StudentVerificationReviewed::class, fn ($n) => $n->outcome === 'approved_without_card');
    expect(Activity::query()->where('description', 'id card verified without card')->exists())->toBeTrue();
});

test('the staff profile page shows the verification and its actions', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    [$student] = studentWithCardToReview($department);
    $profile = $student->student;

    Livewire::actingAs($admin)->test(Show::class, ['student' => $profile])
        ->assertSee('ID card verification')
        ->assertSee('Needs review')
        ->assertSee('SU92BSSEMF22999')
        ->assertSeeHtml('data-test="approve-verification"')
        ->assertSeeHtml('data-test="verify-without-card"');
});

test('an admin officer cannot review a card from another department', function () {
    [$student, $verification] = studentWithCardToReview(Department::factory()->create());
    $studentId = $student->student->ulid;
    $admin = createAdminOfficer(Department::factory()->create());

    Livewire::actingAs($admin)->test(Index::class)
        ->call('startVerificationAction', 'approve', $studentId)
        ->assertNotFound();

    expect($verification->refresh()->status)->toBe(VerificationStatus::NeedsReview);
});

test('a student cannot review cards', function () {
    $department = Department::factory()->create();
    [$student, $verification] = studentWithCardToReview($department);

    Livewire::actingAs($student)->test(Index::class)->assertForbidden();

    expect($verification->refresh()->status)->toBe(VerificationStatus::NeedsReview);
});

test('the admin officer sidebar counts only their own department\'s cards waiting for review', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    studentWithCardToReview($department);
    studentWithCardToReview($department);
    studentWithCardToReview($department, 'rejected');
    studentWithCardToReview(Department::factory()->create());

    $this->actingAs($admin)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['data-test="sidebar-verifications"', 'Student verification', 'data-sidebar-count', '2'], false);

    $this->actingAs(createAdminOfficer(Department::factory()->create()))->get(route('admin.dashboard'))
        ->assertDontSeeHtml('data-sidebar-count');
});

test('the approved filter lists the department\'s approved verifications newest first without actions', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    [$older, $olderVerification] = studentWithCardToReview($department, 'approved');
    [$newer, $newerVerification] = studentWithCardToReview($department, 'approved');
    [$waiting] = studentWithCardToReview($department);
    [$other] = studentWithCardToReview(Department::factory()->create(), 'approved');

    $olderVerification->update(['reviewed_at' => now()->subDay(), 'reviewed_by' => $admin->id, 'method' => VerificationMethod::Manual, 'card_path' => null]);
    $newerVerification->update(['reviewed_at' => now(), 'method' => VerificationMethod::Automatic, 'card_path' => null]);

    Livewire::actingAs($admin)->test(Index::class)
        ->set('status', 'approved')
        ->assertSeeInOrder([$newer->name, $older->name])
        ->assertSee($admin->name)
        ->assertSee('Automatic')
        ->assertSee('Approved by staff')
        ->assertDontSee($waiting->name)
        ->assertDontSee($other->name)
        ->assertDontSeeHtml('data-test="approve-verification"')
        ->assertDontSee('View card');
});

test('the status filter uses the clearer option labels', function () {
    Livewire::actingAs(createAdminOfficer(Department::factory()->create()))->test(Index::class)
        ->assertSee('Waiting for decision')
        ->assertSee('Waiting and rejected')
        ->assertSee('Approved');
});
