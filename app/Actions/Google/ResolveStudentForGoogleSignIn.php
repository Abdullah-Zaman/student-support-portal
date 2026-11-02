<?php

namespace App\Actions\Google;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Registration\StudentEmailDomain;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Contracts\User as SocialiteUser;

/**
 * Decides what a student's Google account may do: sign in to an existing
 * student account (activating it when it was still pending), or, when no
 * account has that email, go on to register. Only a verified Google
 * account of the university domain is accepted.
 */
class ResolveStudentForGoogleSignIn
{
    /**
     * The student to sign in, or null when the verified email has no account yet.
     *
     * @throws ValidationException when the Google account may not be used
     */
    public function handle(SocialiteUser $googleUser): ?User
    {
        $email = StudentEmailDomain::normalize((string) $googleUser->getEmail());
        $raw = method_exists($googleUser, 'getRaw') ? $googleUser->getRaw() : [];

        if (! in_array($raw['email_verified'] ?? false, [true, 'true'], true)) {
            $this->fail(__('Google did not confirm this email address.'));
        }

        $hostedDomain = $raw['hd'] ?? null;
        $wrongHostedDomain = $hostedDomain !== null
            && strtolower((string) $hostedDomain) !== ltrim(StudentEmailDomain::DOMAIN, '@');

        if (! StudentEmailDomain::isValid($email) || $wrongHostedDomain) {
            $this->fail(__('Use your university Google account ending in :domain.', ['domain' => StudentEmailDomain::DOMAIN]));
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            return null;
        }

        if ($user->staffRole() !== null || ! $user->hasRole(RoleName::Student->value)) {
            $this->fail(__('This account cannot use Google sign-in. Log in with your email and password.'));
        }

        if ($user->status === UserStatus::Suspended) {
            $this->fail(__('Your account has been suspended. Contact the SE Department Admin Office.'));
        }

        if ($user->status === UserStatus::PendingVerification || $user->email_verified_at === null) {
            $user->forceFill([
                'email_verified_at' => $user->email_verified_at ?? now(),
                'status' => UserStatus::Active,
            ])->save();
        }

        return $user;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['email' => $message]);
    }
}
