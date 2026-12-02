<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;

class EmailLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleName::AdminOfficer->value) && $user->department_id !== null;
    }
}
