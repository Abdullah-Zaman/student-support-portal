<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\SystemAlert;
use App\Models\User;

class SystemAlertPolicy
{
    /**
     * System alerts are for the Super Admin only.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value);
    }

    public function update(User $user, SystemAlert $alert): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value);
    }
}
