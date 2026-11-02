<?php

namespace App\Actions\Applications;

use App\Models\Application;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Moves the date until which the student may reopen a finished
 * application. The staff member is recorded in the activity log with the
 * old and new deadline.
 */
class ExtendReopenDeadline
{
    public function handle(Application $application, User $actor, CarbonInterface $until): void
    {
        $old = $application->studentReopenDeadline();

        $application->update(['reopen_until' => $until]);

        activity()
            ->causedBy($actor)
            ->performedOn($application)
            ->withProperties([
                'old_deadline' => $old?->toIso8601String(),
                'new_deadline' => $until->toIso8601String(),
            ])
            ->log('reopen deadline extended');
    }
}
