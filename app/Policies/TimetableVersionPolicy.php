<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Enums\TimetableVersionStatus;
use App\Models\Department;
use App\Models\TimetableVersion;
use App\Models\User;

/**
 * Timetable versions are managed only by their department's Admin
 * Officer and by Super Admin. Students never touch a version directly:
 * they only see the classes of their department's published version.
 */
class TimetableVersionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([RoleName::AdminOfficer->value, RoleName::SuperAdmin->value]);
    }

    public function view(User $user, TimetableVersion $version): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return $user->hasRole(RoleName::AdminOfficer->value)
            && $user->department_id === $version->department_id;
    }

    /**
     * The read-only department timetable explorer: every signed-in user.
     * It only ever shows the published timetable of the department the
     * component resolves for them.
     */
    public function exploreDepartment(User $user): bool
    {
        return true;
    }

    /**
     * The read-only search and statistics over a department's published
     * timetable: that department's Admin Officer, or Super Admin.
     */
    public function explore(User $user, ?int $departmentId): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        if ($user->hasRole(RoleName::Dean->value)) {
            return $this->deanReviews($user, $departmentId);
        }

        return $user->hasAnyRole([RoleName::AdminOfficer->value, RoleName::Hod->value, RoleName::Student->value])
            && $departmentId !== null
            && $user->department_id === $departmentId;
    }

    /**
     * A Dean reads the departments of their own faculty.
     */
    private function deanReviews(User $user, ?int $departmentId): bool
    {
        return $user->faculty_id !== null
            && $departmentId !== null
            && Department::query()->whereKey($departmentId)->where('faculty_id', $user->faculty_id)->exists();
    }

    /**
     * The timetable page itself: managers, plus the HOD who gets it
     * read-only (every write ability above stays closed to them).
     */
    public function viewPage(User $user): bool
    {
        return $this->viewAny($user)
            || ($user->hasRole(RoleName::Hod->value) && $user->department_id !== null)
            || ($user->hasRole(RoleName::Dean->value) && $user->faculty_id !== null);
    }

    /**
     * Read-only look at the published version of the HOD's own department.
     */
    public function browse(User $user, TimetableVersion $version): bool
    {
        if ($this->view($user, $version)) {
            return true;
        }

        if ($version->status !== TimetableVersionStatus::Published) {
            return false;
        }

        if ($user->hasRole(RoleName::Dean->value)) {
            return $this->deanReviews($user, $version->department_id);
        }

        return $user->hasRole(RoleName::Hod->value)
            && $user->department_id === $version->department_id;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Publishing a draft and restoring an archived version are the same
     * action: it becomes the one version students see.
     */
    public function publish(User $user, TimetableVersion $version): bool
    {
        return $this->view($user, $version);
    }

    /**
     * Download the original uploaded workbook.
     */
    public function download(User $user, TimetableVersion $version): bool
    {
        return $this->view($user, $version);
    }

    /**
     * No delete: versions are kept so an older one can be restored.
     */
    public function delete(User $user, TimetableVersion $version): bool
    {
        return false;
    }
}
