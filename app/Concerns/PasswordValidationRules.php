<?php

namespace App\Concerns;

use App\Rules\PasswordWithoutPersonalDetails;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;

trait PasswordValidationRules
{
    /**
     * Get the validation rules used to validate passwords. Pass the name
     * and email the password must not contain.
     *
     * @return array<int, Password|ValidationRule|array<mixed>|string>
     */
    protected function passwordRules(?string $name = null, ?string $email = null): array
    {
        return [
            'required',
            'string',
            Password::default(),
            new PasswordWithoutPersonalDetails($name, $email),
            'confirmed',
        ];
    }

    /**
     * Get the validation rules used to validate the current password.
     *
     * @return array<int, Password|ValidationRule|array<mixed>|string>
     */
    protected function currentPasswordRules(): array
    {
        return ['required', 'string', 'current_password'];
    }
}
