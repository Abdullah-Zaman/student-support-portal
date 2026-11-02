<?php

namespace App\Actions\Google;

use App\Models\GoogleAccount;
use App\Models\User;
use App\Support\Registration\StudentEmailDomain;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Contracts\User as SocialiteUser;

/**
 * The single Google sign-in decision for every role. The account is found
 * by the Google email and the role picks the existing rules: staff go
 * through FindStaffForGoogleSignIn, students (and unknown university
 * emails) through ResolveStudentForGoogleSignIn.
 */
class ResolveGoogleSignIn
{
    public function __construct(
        private FindStaffForGoogleSignIn $findStaff,
        private ResolveStudentForGoogleSignIn $resolveStudent,
    ) {}

    /**
     * The user to sign in, or null when a university email has no account
     * yet and should go on to student registration.
     *
     * @throws ValidationException when the Google account may not sign in
     */
    public function handle(SocialiteUser $googleUser): ?User
    {
        $email = StudentEmailDomain::normalize((string) $googleUser->getEmail());

        $user = User::query()->where('email', $email)->first()
            ?? GoogleAccount::query()->where('google_email', $email)->first()?->user;

        if ($user?->staffRole() !== null) {
            return $this->findStaff->handle($googleUser);
        }

        if ($user === null && ! StudentEmailDomain::isValid($email)) {
            throw ValidationException::withMessages([
                'email' => __('Use your university Google account ending in :domain.', ['domain' => StudentEmailDomain::DOMAIN]),
            ]);
        }

        return $this->resolveStudent->handle($googleUser);
    }
}
