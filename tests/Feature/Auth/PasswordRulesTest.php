<?php

use App\Models\User;
use App\Rules\PasswordWithoutPersonalDetails;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

test('a password under ten characters is rejected', function () {
    $validator = Validator::make(['password' => 'Abcdef123'], ['password' => [Password::default()]]);

    expect($validator->fails())->toBeTrue();
});

test('a password of ten characters that is not breached is accepted', function () {
    $validator = Validator::make(['password' => 'quiet-river-42'], ['password' => [Password::default()]]);

    expect($validator->passes())->toBeTrue();
});

test('a breached password is rejected', function () {
    $hash = strtoupper(sha1('Password12345'));
    Http::swap(new HttpFactory);
    Http::fake(['api.pwnedpasswords.com/*' => Http::response(substr($hash, 5).':9000')]);

    $validator = Validator::make(['password' => 'Password12345'], ['password' => [Password::default()]]);

    expect($validator->fails())->toBeTrue();
});

test('resetting to a weak password is refused and the old password keeps working', function () {
    $user = User::factory()->create(['password' => 'short']);
    $token = PasswordBroker::createToken($user);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'short1234',
        'password_confirmation' => 'short1234',
    ])->assertSessionHasErrors('password');

    expect(Hash::check('short', $user->fresh()->password))->toBeTrue();
});

test('a password containing the email or a name word is rejected', function (string $password) {
    $validator = Validator::make(['password' => $password], [
        'password' => [new PasswordWithoutPersonalDetails('Ayesha Khan', 'su92-bssem-f22-171@superior.edu.pk')],
    ]);

    expect($validator->fails())->toBeTrue();
})->with([
    'name word' => 'my-AYESHA-secret-9',
    'email local part' => 'xx-SU92-BSSEM-F22-171-xx',
    'whole email' => 'su92-bssem-f22-171@superior.edu.pk',
]);

test('a password without personal details is accepted', function () {
    $validator = Validator::make(['password' => 'quiet-river-42'], [
        'password' => [new PasswordWithoutPersonalDetails('Ayesha Khan', 'ayesha@superior.edu.pk')],
    ]);

    expect($validator->passes())->toBeTrue();
});

test('resetting to a password that contains the account name is refused', function () {
    $user = User::factory()->create(['name' => 'Ayesha Khan', 'password' => 'short']);
    $token = PasswordBroker::createToken($user);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'ayesha-quiet-river',
        'password_confirmation' => 'ayesha-quiet-river',
    ])->assertSessionHasErrors('password');

    expect(Hash::check('short', $user->fresh()->password))->toBeTrue();
});

test('the password forms show the checklist and a disabled-until-valid button', function () {
    $this->get(route('register'))
        ->assertSee('password-checklist', false)
        ->assertSee('data-pw-password', false)
        ->assertSee("We'll also check this password hasn't appeared in a known data leak.");
});
