<?php

use App\Enums\UserStatus;
use App\Livewire\Auth\Register;
use App\Livewire\Settings\Security;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

/**
 * @param  array<string, mixed>  $overrides
 */
function fakeStudentGoogle(string $email, array $overrides = []): void
{
    Socialite::fake('google', GoogleUser::fake(array_merge([
        'id' => 'google-student-1',
        'name' => 'Google Name',
        'email' => $email,
        'email_verified' => true,
        'hd' => 'superior.edu.pk',
    ], $overrides)));
}

function studentGoogleCallback(): TestResponse
{
    return test()->withSession(['google_oauth_intent' => 'login'])->get(route('google.callback'));
}

/**
 * @param  array<string, mixed>  $state
 */
function studentWithEmail(string $email, array $state = []): User
{
    $student = createStudentUser();
    $student->forceFill(array_merge(['email' => $email], $state))->save();

    return $student->refresh();
}

test('an active student signs in with Google', function () {
    $student = studentWithEmail('su92-bssem-f22-171@superior.edu.pk');
    fakeStudentGoogle($student->email);

    studentGoogleCallback()->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($student);
    expect($student->refresh()->last_login_at)->not->toBeNull();
    $this->assertDatabaseHas('activity_log', ['description' => 'login', 'causer_id' => $student->id]);
});

test('a pending student is verified, activated and signed in by Google', function () {
    $student = studentWithEmail('su92-bssem-f22-172@superior.edu.pk', ['status' => UserStatus::PendingVerification, 'email_verified_at' => null]);
    fakeStudentGoogle($student->email);

    studentGoogleCallback()->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($student);
    expect($student->refresh()->status)->toBe(UserStatus::Active)
        ->and($student->email_verified_at)->not->toBeNull();
});

test('a suspended student is refused with the password-login message', function () {
    $student = studentWithEmail('su92-bssem-f22-173@superior.edu.pk', ['status' => UserStatus::Suspended]);
    fakeStudentGoogle($student->email);

    studentGoogleCallback()
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'Your account has been suspended. Contact the SE Department Admin Office.']);

    $this->assertGuest();
});

test('a staff email goes through the staff rules and lands on the staff dashboard', function () {
    $admin = createAdminOfficer();
    $admin->update(['email' => 'office@superior.edu.pk']);
    fakeStudentGoogle('office@superior.edu.pk');

    studentGoogleCallback()->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($admin);
});

test('the Google account is refused when', function (string $email, array $overrides, string $error) {
    fakeStudentGoogle($email, $overrides);
    $usersBefore = User::query()->count();

    studentGoogleCallback()
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => $error]);

    $this->assertGuest();
    expect(User::query()->count())->toBe($usersBefore)
        ->and(session()->has('student_google_registration'))->toBeFalse();
})->with([
    'the email is outside @superior.edu.pk' => ['someone@gmail.com', [], 'Use your university Google account ending in @superior.edu.pk.'],
    'the hosted domain is another domain' => ['su92-bssem-f22-174@superior.edu.pk', ['hd' => 'other.edu'], 'Use your university Google account ending in @superior.edu.pk.'],
    'Google has not verified the email' => ['su92-bssem-f22-175@superior.edu.pk', ['email_verified' => false], 'Google did not confirm this email address.'],
    'Google does not say the email is verified' => ['su92-bssem-f22-176@superior.edu.pk', ['email_verified' => null], 'Google did not confirm this email address.'],
]);

test('an unknown verified email is sent to the registration form with the email locked', function () {
    seedAcademicStructure();
    fakeStudentGoogle('su92-bssem-f22-171@superior.edu.pk');

    studentGoogleCallback()->assertRedirect(route('register'));

    $this->assertGuest();
    expect(session('student_google_registration'))->toBe(['email' => 'su92-bssem-f22-171@superior.edu.pk', 'name' => 'Google Name']);

    Livewire::test(Register::class)
        ->assertSet('viaGoogle', true)
        ->assertSet('email', 'su92-bssem-f22-171@superior.edu.pk')
        ->assertSet('name', 'Google Name')
        ->assertSeeHtml('readonly');
});

test('a Google registration creates an active, verified student whatever email is sent', function () {
    seedAcademicStructure();
    session(['student_google_registration' => ['email' => 'su92-bssem-f22-171@superior.edu.pk', 'name' => 'Google Name']]);

    Livewire::test(Register::class)
        ->set('email', 'su92-bssem-f22-999@superior.edu.pk')
        ->set('name', 'Ayesha Khan')
        ->set('program', 'BSSE')
        ->set('registration_no', 'SU92-BSSEM-F22-171')
        ->set('current_semester', '5')
        ->call('register')
        ->assertRedirect(route('dashboard', absolute: false));

    $user = User::query()->where('email', 'su92-bssem-f22-171@superior.edu.pk')->firstOrFail();

    expect(User::query()->where('email', 'su92-bssem-f22-999@superior.edu.pk')->exists())->toBeFalse()
        ->and($user->status)->toBe(UserStatus::Active)
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->has_password)->toBeFalse()
        ->and($user->hasRole('student'))->toBeTrue()
        ->and($user->student->registration_no)->toBe('SU92-BSSEM-F22-171')
        ->and(session()->has('student_google_registration'))->toBeFalse();

    $this->assertAuthenticatedAs($user);
});

test('a Google registration still needs the normal fields and a matching registration number', function () {
    seedAcademicStructure();
    session(['student_google_registration' => ['email' => 'su92-bssem-f22-171@superior.edu.pk', 'name' => 'Google Name']]);

    Livewire::test(Register::class)
        ->set('program', 'BSSE')
        ->set('registration_no', 'SU92-BSSEM-F22-555')
        ->set('current_semester', '5')
        ->call('register')
        ->assertHasErrors(['email']);

    Livewire::test(Register::class)->call('register')->assertHasErrors(['program', 'registration_no', 'current_semester']);

    $this->assertGuest();
});

test('a Google registration can set an optional password', function () {
    seedAcademicStructure();
    session(['student_google_registration' => ['email' => 'su92-bssem-f22-171@superior.edu.pk', 'name' => 'Google Name']]);

    Livewire::test(Register::class)
        ->set('program', 'BSSE')
        ->set('registration_no', 'SU92-BSSEM-F22-171')
        ->set('current_semester', '5')
        ->set('password', 'a-Strong-pass-123')
        ->set('password_confirmation', 'a-Strong-pass-123')
        ->call('register')
        ->assertHasNoErrors();

    $user = User::query()->where('email', 'su92-bssem-f22-171@superior.edu.pk')->firstOrFail();

    expect($user->has_password)->toBeTrue();
});

test('the Google mode of the registration form cannot be switched on by the client', function () {
    seedAcademicStructure();

    Livewire::test(Register::class)->set('viaGoogle', true);
})->throws(Exception::class, 'Cannot update locked property');

test('a student without a password can set one without confirming a current password', function () {
    $student = createStudentUser();
    $student->forceFill(['has_password' => false])->save();

    $this->actingAs($student)->get(route('security.edit'))->assertOk();

    Livewire::actingAs($student)->test(Security::class)
        ->set('password', 'a-Strong-pass-123')
        ->set('password_confirmation', 'a-Strong-pass-123')
        ->call('updatePassword')
        ->assertHasNoErrors();

    expect($student->refresh()->has_password)->toBeTrue();
});

test('the single sign-in redirect asks Google for the basic scopes only', function () {
    config(['services.google.client_id' => 'client-id', 'services.google.client_secret' => 'secret']);

    $location = $this->get(route('google.login'))->assertRedirect()->headers->get('Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect(explode(' ', $query['scope']))->toEqualCanonicalizing(['openid', 'email', 'profile'])
        ->and($location)->not->toContain('gmail')
        ->and(session('google_oauth_intent'))->toBe('login');
});

test('the login page shows one Google button and the registration page its own', function () {
    seedAcademicStructure();
    config(['services.google.client_id' => 'client-id']);

    $this->get(route('login'))
        ->assertSee('google-student-button', false)
        ->assertDontSee('google-login-button', false)
        ->assertDontSee('Sign in with Google');
    expect(substr_count($this->get(route('login'))->getContent(), route('google.login')))->toBe(1);
    $this->get(route('register'))->assertSee('google-register-button', false);
});
