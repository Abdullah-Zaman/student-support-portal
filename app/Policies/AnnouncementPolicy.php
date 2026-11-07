<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Announcement;
use App\Models\User;

class AnnouncementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::Student->value,
            RoleName::AdminOfficer->value,
            RoleName::Hod->value,
            RoleName::Dean->value,
            RoleName::SuperAdmin->value,
        ]);
    }

    public function view(User $user, Announcement $announcement): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        if ($user->hasAnyRole([RoleName::AdminOfficer->value, RoleName::Hod->value])) {
            return $user->department_id === $announcement->department_id;
        }

        if ($user->hasRole(RoleName::Dean->value)) {
            return $this->isInDeanFaculty($user, $announcement);
        }

        // Students only ever see published, active, in-window announcements
        // for their own department — drafts stay admin-only.
        return $user->department_id === $announcement->department_id
            && $announcement->isCurrentlyVisible();
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::AdminOfficer->value,
            RoleName::Hod->value,
            RoleName::Dean->value,
            RoleName::SuperAdmin->value,
        ]);
    }

    /**
     * Staff edit only what they posted themselves; everyone else in the
     * shared list is view only. The Super Admin can still moderate all.
     */
    public function update(User $user, Announcement $announcement): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return $this->create($user)
            && $announcement->created_by === $user->id
            && $this->view($user, $announcement);
    }

    /**
     * Students acknowledge only a current announcement of their own
     * department, and only for themselves.
     */
    public function acknowledge(User $user, Announcement $announcement): bool
    {
        return $user->hasRole(RoleName::Student->value)
            && $user->department_id === $announcement->department_id
            && $announcement->isCurrentlyVisible();
    }

    public function delete(User $user, Announcement $announcement): bool
    {
        return $this->update($user, $announcement);
    }

    private function isInDeanFaculty(User $user, Announcement $announcement): bool
    {
        return $user->faculty_id !== null
            && $announcement->department()->withoutGlobalScopes()->where('faculty_id', $user->faculty_id)->exists();
    }
}
