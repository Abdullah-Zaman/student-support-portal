<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\StudentVerification;
use App\Models\User;

class StudentVerificationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([RoleName::AdminOfficer->value, RoleName::SuperAdmin->value]);
    }

    /**
     * Who may see the card image and the details read from it: the
     * student themselves, their department's Admin Officer and the
     * Super Admin.
     */
    public function viewCard(User $user, StudentVerification $verification): bool
    {
        return $user->id === $verification->student->user_id || $this->review($user, $verification);
    }

    /**
     * Who may approve, reject or verify without a card: the department's
     * Admin Officer and the Super Admin.
     */
    public function review(User $user, StudentVerification $verification): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return $user->hasRole(RoleName::AdminOfficer->value)
            && $user->department_id !== null
            && $user->department_id === $verification->student->user->department_id;
    }
}
