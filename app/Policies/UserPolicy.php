<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\Scopes\AdminDepartmentScope;
use App\Models\User;
use App\Support\TestUserCreation;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value);
    }

    /**
     * The test-user tool: Super Admin only, and only while the tool is
     * enabled (flag on, not production).
     */
    public function createTest(User $user): bool
    {
        return TestUserCreation::enabled() && $user->hasRole(RoleName::SuperAdmin->value);
    }

    public function update(User $user, User $target): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value);
    }

    /**
     * A Super Admin may not suspend themselves, and the last remaining
     * active Super Admin may never be suspended.
     */
    public function suspend(User $user, User $target): bool
    {
        if (! $user->hasRole(RoleName::SuperAdmin->value)) {
            return false;
        }

        if ($user->id === $target->id) {
            return false;
        }

        if ($target->hasRole(RoleName::SuperAdmin->value) && $this->isLastActiveSuperAdmin($target)) {
            return false;
        }

        return true;
    }

    /**
     * Switching a user's mailbox on or off: Super Admin only. Switching
     * it on also needs an eligible role; switching it off is always allowed
     * (the kill switch).
     */
    public function toggleMailbox(User $user, User $target, bool $enable = true): bool
    {
        if (! $user->hasRole(RoleName::SuperAdmin->value)) {
            return false;
        }

        return ! $enable || $target->isMailboxEligible();
    }

    /**
     * Permanently deleting an account: Super Admin only, never yourself
     * and never the last active Super Admin.
     */
    public function delete(User $user, User $target): bool
    {
        return $this->suspend($user, $target);
    }

    public function reactivate(User $user, User $target): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value);
    }

    /**
     * A profile photo: always your own; any staff member's photo to every
     * logged-in user; a student's photo only to the Super Admin, the Admin
     * Officer of the student's department, and an HOD or Dean the
     * student's application was forwarded to.
     */
    public function viewPhoto(User $user, User $owner): bool
    {
        if ($user->is($owner) || $owner->staffRole() !== null) {
            return true;
        }

        if (! $owner->hasRole(RoleName::Student->value)) {
            return false;
        }

        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        if ($user->hasRole(RoleName::AdminOfficer->value)) {
            return $user->department_id !== null && $user->department_id === $owner->department_id;
        }

        if ($user->isReviewer() && $owner->student !== null) {
            return Application::withoutGlobalScope(AdminDepartmentScope::class)
                ->where('student_id', $owner->student->id)
                ->forwardedTo($user)
                ->exists();
        }

        return false;
    }

    private function isLastActiveSuperAdmin(User $target): bool
    {
        return User::query()
            ->role(RoleName::SuperAdmin->value)
            ->where('status', UserStatus::Active)
            ->where('id', '!=', $target->id)
            ->doesntExist();
    }
}
