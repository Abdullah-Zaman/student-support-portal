<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\EmailLog;
use App\Models\Student;
use App\Models\User;

class EmailLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value)
            || ($user->hasRole(RoleName::AdminOfficer->value) && $user->department_id !== null);
    }

    /**
     * One student's emails: the Super Admin for anyone, an Admin Officer
     * only for a student currently in their own department.
     */
    public function viewStudent(User $user, Student $student): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return $this->viewAny($user) && $student->user->department_id === $user->department_id;
    }

    public function delete(User $user, EmailLog $emailLog): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value);
    }
}
