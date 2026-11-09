<?php

use App\Models\User;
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
