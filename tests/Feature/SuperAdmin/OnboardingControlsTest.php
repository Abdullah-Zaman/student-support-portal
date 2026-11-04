<?php

use App\Enums\OnboardingRequirement;
use App\Enums\VerificationStatus;
use App\Livewire\Admin\Students\Show;
use App\Livewire\Student\Onboarding;
use App\Livewire\SuperAdmin\Settings\Edit;
use App\Models\Department;
use App\Models\Setting;
use App\Models\StudentVerification;
use App\Models\TimetableClass;
use App\Models\TimetableVersion;
use App\Support\OnboardingRequirements;
use App\Support\Verification\CardTextReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    createRoles();
    Storage::fake('local');
    enableOnboarding();
});

function switchOff(string $settingKey): void
{
    Setting::set($settingKey, '0');
}

function publishSectionsFor($student): void
{
    $version = TimetableVersion::factory()->published()->create(['department_id' => $student->department_id]);
    $semester = $student->student->current_semester;
    $code = $student->student->program->code;
    TimetableClass::factory()->forSections(["{$code}-{$semester}A"])->create(['timetable_version_id' => $version->id]);
}

function uploadWrongCard($student)
{
    return Livewire::actingAs($student)
        ->test(Onboarding::class)
        ->set('card', UploadedFile::fake()->image('card.jpg', 800, 500))
        ->call('uploadCard');
}

test('the Super Admin can switch every onboarding requirement on and off', function () {
    $superAdmin = createSuperAdmin();
    $properties = [
        'onboarding_enabled' => OnboardingRequirements::ENABLED_SETTING,
        'onboarding_require_id_card' => OnboardingRequirements::REQUIRE_ID_CARD_SETTING,
        'onboarding_check_name' => OnboardingRequirements::CHECK_NAME_SETTING,
        'onboarding_check_registration_no' => OnboardingRequirements::CHECK_REGISTRATION_NO_SETTING,
        'onboarding_require_photo' => OnboardingRequirements::REQUIRE_PHOTO_SETTING,
        'onboarding_require_section' => OnboardingRequirements::REQUIRE_SECTION_SETTING,
    ];

    $component = Livewire::actingAs($superAdmin)->test(Edit::class);

    foreach ($properties as $property => $key) {
        $component->set($property, false);
    }

    $component->call('save')->assertHasNoErrors();

    foreach ($properties as $key) {
        expect(Setting::get($key))->toBe('0');
    }

    foreach (array_keys($properties) as $property) {
        $component->set($property, true);
    }

    $component->call('save');

    foreach ($properties as $key) {
        expect(Setting::get($key))->toBe('1');
    }
});

test('an admin officer cannot open or change the onboarding settings', function () {
    $this->actingAs(createAdminOfficer())->get(route('super-admin.settings.edit'))->assertForbidden();
});

test('with the overall gate off nobody is redirected', function () {
    $student = onboardingStudent();
    $this->actingAs($student)->get(route('student.dashboard'))->assertRedirect(route('student.onboarding'));

    switchOff(OnboardingRequirements::ENABLED_SETTING);

    $this->actingAs($student)->get(route('student.dashboard'))->assertOk();
});

test('turning a requirement off removes it for everyone straight away', function (string $settingKey, OnboardingRequirement $requirement) {
    $student = onboardingStudent();
    publishSectionsFor($student);

    expect(OnboardingRequirements::pendingFor($student))->toContain($requirement);

    switchOff($settingKey);

    expect(OnboardingRequirements::pendingFor($student))->not->toContain($requirement);
})->with([
    'ID card' => [OnboardingRequirements::REQUIRE_ID_CARD_SETTING, OnboardingRequirement::IdCard],
    'profile photo' => [OnboardingRequirements::REQUIRE_PHOTO_SETTING, OnboardingRequirement::ProfilePhoto],
    'section' => [OnboardingRequirements::REQUIRE_SECTION_SETTING, OnboardingRequirement::Section],
]);

test('with every step off the student reaches the portal', function () {
    $student = onboardingStudent();
    publishSectionsFor($student);

    foreach ([OnboardingRequirements::REQUIRE_ID_CARD_SETTING, OnboardingRequirements::REQUIRE_PHOTO_SETTING, OnboardingRequirements::REQUIRE_SECTION_SETTING] as $key) {
        switchOff($key);
    }

    $this->actingAs($student)->get(route('student.dashboard'))->assertOk();
});

test('with the name check off, a card with a different name is accepted when the registration number matches', function () {
    $student = onboardingStudent();
    switchOff(OnboardingRequirements::CHECK_NAME_SETTING);
    fakeCardReader(cardText(name: 'Somebody Else Entirely'));

    uploadWrongCard($student);

    expect(StudentVerification::query()->sole()->status)->toBe(VerificationStatus::Approved);
});

test('with the registration number check off, a card with another number is accepted when the name matches', function () {
    $student = onboardingStudent();
    switchOff(OnboardingRequirements::CHECK_REGISTRATION_NO_SETTING);
    fakeCardReader(cardText(registrationNo: 'SU92-BSSEM-F22-999'));

    uploadWrongCard($student);

    expect(StudentVerification::query()->sole()->status)->toBe(VerificationStatus::Approved);
});

test('with both card checks on, a wrong name and number are both reported', function () {
    $student = onboardingStudent();
    fakeCardReader(cardText(name: 'Somebody Else Entirely', registrationNo: 'SU92-BSSEM-F22-999'));

    uploadWrongCard($student)
        ->assertSee('The registration number on the card does not match the one in your account.')
        ->assertSee('The name on the card does not match the name in your account.');
});

test('with both card checks off, an uploaded card is accepted without being read', function () {
    $student = onboardingStudent();
    switchOff(OnboardingRequirements::CHECK_NAME_SETTING);
    switchOff(OnboardingRequirements::CHECK_REGISTRATION_NO_SETTING);
    app()->instance(CardTextReader::class, new class implements CardTextReader
    {
        public function read(string $absolutePath, ?Closure $isEnough = null): never
        {
            throw new RuntimeException('The card must not be read.');
        }
    });

    uploadWrongCard($student);

    expect(StudentVerification::query()->sole()->status)->toBe(VerificationStatus::Approved);
});

test('an admin officer can exempt a student of their department from onboarding, with a reason', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $profile = $student->student;

    $this->actingAs($student)->get(route('student.dashboard'))->assertRedirect(route('student.onboarding'));

    Livewire::actingAs($admin)->test(Show::class, ['student' => $profile])
        ->set('onboarding_exempt', true)
        ->call('saveOnboardingOverride')
        ->assertHasErrors(['onboarding_reason']);

    Livewire::actingAs($admin)->test(Show::class, ['student' => $profile])
        ->set('onboarding_exempt', true)
        ->set('onboarding_reason', 'Exchange student, joined mid-term.')
        ->call('saveOnboardingOverride')
        ->assertHasNoErrors();

    $profile->refresh();
    expect($profile->onboarding_exempt)->toBeTrue()
        ->and($profile->onboarding_override_reason)->toBe('Exchange student, joined mid-term.');
    expect(OnboardingRequirements::pendingFor($student->refresh()))->toBe([]);
    $this->actingAs($student)->get(route('student.dashboard'))->assertOk();

    expect(Activity::query()->where('subject_type', $profile->getMorphClass())->where('subject_id', $profile->id)->where('event', 'updated')->exists())->toBeTrue();
});

test('a single requirement can be marked satisfied for one student only', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $other = createStudentUser($department);
    $profile = $student->student;

    Livewire::actingAs($admin)->test(Show::class, ['student' => $profile])
        ->set('onboarding_satisfied', [OnboardingRequirement::IdCard->value])
        ->set('onboarding_reason', 'Card is with the Registrar.')
        ->call('saveOnboardingOverride')
        ->assertHasNoErrors();

    expect(OnboardingRequirements::pendingFor($student->refresh()))
        ->not->toContain(OnboardingRequirement::IdCard)
        ->toContain(OnboardingRequirement::ProfilePhoto);
    expect(OnboardingRequirements::pendingFor($other))->toContain(OnboardingRequirement::IdCard);

    Livewire::actingAs($admin)->test(Show::class, ['student' => $profile])
        ->set('onboarding_satisfied', [])
        ->call('saveOnboardingOverride')
        ->assertHasNoErrors();

    expect($profile->refresh()->onboarding_override_reason)->toBeNull();
    expect(OnboardingRequirements::pendingFor($student->refresh()))->toContain(OnboardingRequirement::IdCard);
});

test('the Super Admin can override any department and an admin officer only their own', function () {
    $own = Department::factory()->create();
    $otherStudent = createStudentUser(Department::factory()->create());
    $otherProfile = $otherStudent->student;
    $admin = createAdminOfficer($own);

    Livewire::actingAs($admin)->test(Show::class, ['student' => $otherProfile])->assertForbidden();

    Livewire::actingAs(createSuperAdmin())->test(Show::class, ['student' => $otherProfile])
        ->set('onboarding_exempt', true)
        ->set('onboarding_reason', 'Approved by the Dean.')
        ->call('saveOnboardingOverride')
        ->assertHasNoErrors();

    expect($otherProfile->refresh()->onboarding_exempt)->toBeTrue();
});

test('a student cannot exempt themselves', function () {
    $student = createStudentUser();

    expect(Gate::forUser($student)->allows('overrideOnboarding', $student->student))->toBeFalse();
});
