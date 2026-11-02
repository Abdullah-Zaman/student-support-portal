<?php

namespace App\Policies;

use App\Enums\ForwardTarget;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\User;

class ApplicationPolicy
{
    /**
     * Listing is always allowed; which rows come back is enforced by
     * query scoping (ScopedToAdminDepartment, the student's own relation,
     * or Application::forwardedTo for an HOD/Dean), not by this policy.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::Student->value,
            RoleName::AdminOfficer->value,
            RoleName::SuperAdmin->value,
            RoleName::Hod->value,
            RoleName::Dean->value,
        ]);
    }

    /**
     * An HOD or Dean may only open applications forwarded to them.
     */
    public function view(User $user, Application $application): bool
    {
        if ($user->isReviewer()) {
            return $application->isForwardedTo($user);
        }

        return $this->ownsOrManages($user, $application);
    }

    /**
     * Admin Officer, HOD and Dean may forward to any other of those roles
     * or the Registrar, never to themselves (ForwardTarget::allowedFrom).
     * The Admin Officer acts on their own department's applications; an
     * HOD or Dean only on applications forwarded to them (so only in
     * their own department or faculty). Nothing final is forwarded.
     */
    public function forward(User $user, Application $application, ForwardTarget $target): bool
    {
        $role = $user->staffRole();

        if ($role === null || $application->isFinal() || ! in_array($target, ForwardTarget::allowedFrom($role), true)) {
            return false;
        }

        return $role->isReviewer()
            ? $application->isForwardedTo($user)
            : $this->manages($user, $application);
    }

    /**
     * Recommended / Not recommended / Comment, by the HOD or Dean the
     * application was forwarded to.
     */
    public function remark(User $user, Application $application): bool
    {
        return $user->isReviewer()
            && ! $application->isFinal()
            && $application->isForwardedTo($user);
    }

    /**
     * The Conversations panel is for the department's Admin Officers and
     * the HOD/Dean the application was forwarded to. Which conversations
     * they see is decided by the conversation policy. Never students or
     * the Super Admin.
     */
    public function viewCorrespondence(User $user, Application $application): bool
    {
        if ($user->isReviewer()) {
            return $application->isForwardedTo($user);
        }

        return $user->hasRole(RoleName::AdminOfficer->value) && $this->manages($user, $application);
    }

    /**
     * The Closed page (Recently closed and Archive) is for the Admin
     * Officer, HOD and Dean. Which rows each sees is decided by the same
     * scopes as their other lists.
     */
    public function viewClosed(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::AdminOfficer->value,
            RoleName::Hod->value,
            RoleName::Dean->value,
        ]);
    }

    /**
     * Choosing how long a finished application stays on one's own
     * "Recently closed" tab: only for an application the person can open.
     */
    public function keepVisible(User $user, Application $application): bool
    {
        return $this->viewClosed($user)
            && $application->status->isFinished()
            && $this->view($user, $application);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(RoleName::Student->value) && $user->status === UserStatus::Active;
    }

    public function respondToRequest(User $user, Application $application): bool
    {
        return $user->hasRole(RoleName::Student->value)
            && $user->student?->id === $application->student_id
            && ! $this->isFinal($application);
    }

    /**
     * A free-text message, from the Admin Officer/Super Admin managing
     * this application, any time it isn't closed/rejected.
     */
    public function sendMessage(User $user, Application $application): bool
    {
        return $this->manages($user, $application) && ! $this->isFinal($application);
    }

    /**
     * Sending an info or document request: unlike a message, never on a
     * finished (closed, resolved or rejected) application, since that
     * would silently move a resolved one back to Info Required.
     */
    public function sendRequest(User $user, Application $application): bool
    {
        return $this->manages($user, $application) && ! $application->status->isFinished();
    }

    /**
     * Only the department's own Admin Officer (or Super Admin), and only
     * once the application is closed, resolved or rejected.
     */
    public function reopen(User $user, Application $application): bool
    {
        return $this->manages($user, $application) && $application->status->isFinished();
    }

    /**
     * A student reopens only their own resolved or closed application,
     * and only before its reopen deadline.
     */
    public function reopenAsStudent(User $user, Application $application): bool
    {
        return $user->hasRole(RoleName::Student->value)
            && $user->student?->id === $application->student_id
            && $application->isReopenableByStudent();
    }

    /**
     * Moving the student's reopen deadline: the department's Admin
     * Officer, or the HOD the application was forwarded to. Never the
     * Dean, and only while the student could still use it (resolved or
     * closed).
     */
    public function extendReopenDeadline(User $user, Application $application): bool
    {
        if ($application->studentReopenDeadline() === null) {
            return false;
        }

        if ($user->hasRole(RoleName::Hod->value)) {
            return $application->isForwardedTo($user);
        }

        return $user->hasRole(RoleName::AdminOfficer->value)
            && $user->department_id === $application->department_id;
    }

    public function updateStatus(User $user, Application $application): bool
    {
        return $this->manages($user, $application);
    }

    public function updatePriority(User $user, Application $application): bool
    {
        return $this->manages($user, $application);
    }

    public function reject(User $user, Application $application): bool
    {
        return $this->manages($user, $application);
    }

    public function resolve(User $user, Application $application): bool
    {
        return $this->manages($user, $application);
    }

    public function close(User $user, Application $application): bool
    {
        return $this->manages($user, $application);
    }

    /**
     * Applications are never deleted.
     */
    public function delete(User $user, Application $application): bool
    {
        return false;
    }

    private function ownsOrManages(User $user, Application $application): bool
    {
        if ($user->hasRole(RoleName::Student->value)) {
            return $user->student?->id === $application->student_id;
        }

        return $this->manages($user, $application);
    }

    private function manages(User $user, Application $application): bool
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return $user->hasRole(RoleName::AdminOfficer->value)
            && $user->department_id === $application->department_id;
    }

    private function isFinal(Application $application): bool
    {
        return $application->isFinal();
    }
}
