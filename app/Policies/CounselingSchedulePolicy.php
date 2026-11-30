<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\CounselingSchedule;
use App\Models\User;

class CounselingSchedulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::AdminOfficer->value,
            RoleName::SuperAdmin->value,
            RoleName::Student->value,
        ]);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole([RoleName::AdminOfficer->value, RoleName::SuperAdmin->value]);
    }

    public function update(User $user, CounselingSchedule $schedule): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return $user->hasRole(RoleName::AdminOfficer->value)
            && $user->department_id === $schedule->department_id;
    }

    public function delete(User $user, CounselingSchedule $schedule): bool
    {
        return $this->update($user, $schedule);
    }
}
