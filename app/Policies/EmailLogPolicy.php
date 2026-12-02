<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\EmailLog;
use App\Models\User;

class EmailLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value)
            || ($user->hasRole(RoleName::AdminOfficer->value) && $user->department_id !== null);
    }

    public function delete(User $user, EmailLog $emailLog): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value);
    }
}
