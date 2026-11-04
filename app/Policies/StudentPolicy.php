<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Student;
use App\Models\User;

class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::Student->value,
            RoleName::AdminOfficer->value,
            RoleName::SuperAdmin->value,
        ]);
    }

    public function view(User $user, Student $student): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        if ($user->hasRole(RoleName::AdminOfficer->value)) {
            return $user->department_id === $student->user->department_id;
        }

        return $user->id === $student->user_id;
    }

    /**
     * The student may only update their own profile (section and photo).
     * Name, registration number, program, batch and semester are
     * staff-managed.
     */
    public function update(User $user, Student $student): bool
    {
        return $user->id === $student->user_id;
    }

    /**
     * Only the student themselves uploads their own ID card.
     */
    public function submitVerification(User $user, Student $student): bool
    {
        return $user->id === $student->user_id && $user->hasRole(RoleName::Student->value);
    }

    /**
     * Super Admin for any department; Admin Officer for their own.
     */
    public function suspend(User $user, Student $student): bool
    {
        return $this->managedBy($user, $student);
    }

    public function reactivate(User $user, Student $student): bool
    {
        return $this->managedBy($user, $student);
    }

    /**
     * Correcting the student's name (e.g. a typo from registration) is an
     * Admin Officer/Super Admin action, distinct from update() above, which
     * is the student editing their own profile.
     */
    public function updateName(User $user, Student $student): bool
    {
        return $this->managedBy($user, $student);
    }

    /**
     * Marking a student's email verified by hand (their old mailbox may no
     * longer exist) is Super Admin only, and only while it is unverified.
     */
    public function markEmailVerified(User $user, Student $student): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value) && $student->user->email_verified_at === null;
    }

    /**
     * Students are never deleted.
     */
    public function delete(User $user, Student $student): bool
    {
        return false;
    }

    /**
     * Editing registration number, program and batch: Super Admin for any
     * department, Admin Officer for their own department's students.
     */
    public function updateProfile(User $user, Student $student): bool
    {
        return $this->managedBy($user, $student);
    }

    /**
     * Overriding a single student's semester (gap, freeze, repeat,
     * re-admission), with the same reach as editing the profile.
     */
    public function overrideSemester(User $user, Student $student): bool
    {
        return $this->managedBy($user, $student);
    }

    /**
     * Exempting a student from onboarding, or marking a single
     * requirement as satisfied: Super Admin for any department, Admin
     * Officer for their own.
     */
    public function overrideOnboarding(User $user, Student $student): bool
    {
        return $this->managedBy($user, $student);
    }

    private function managedBy(User $user, Student $student): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return $user->hasRole(RoleName::AdminOfficer->value)
            && $user->department_id === $student->user->department_id;
    }
}
