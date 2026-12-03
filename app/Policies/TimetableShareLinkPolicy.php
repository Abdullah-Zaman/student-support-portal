<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;

/**
 * Only the department's Admin Officer manages its public timetable link.
 * Super Admin, HOD, Dean and students never do.
 */
class TimetableShareLinkPolicy
{
    public function manage(User $user, ?int $departmentId): bool
    {
        return $user->hasRole(RoleName::AdminOfficer->value)
            && $departmentId !== null
            && $user->department_id === $departmentId;
    }
}
