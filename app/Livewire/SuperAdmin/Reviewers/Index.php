<?php

namespace App\Livewire\SuperAdmin\Reviewers;

use App\Actions\Mailbox\EndStaffAccessOnEmailChange;
use App\Actions\Mailbox\SetMailboxAccess;
use App\Actions\Staff\DeleteStaffAccount;
use App\Actions\Staff\InviteStaff;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use Closure;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * HOD and Dean accounts. An HOD belongs to one department and a Dean to
 * one faculty; each department has at most one active HOD and each
 * faculty at most one active Dean, so every forward has one recipient.
 */
#[Title('HODs & Deans')]
class Index extends Component
{
    use WithPagination;

    public ?string $editing_id = null;

    public string $role = '';

    public string $name = '';

    public string $email = '';

    public string $department_id = '';

    public string $faculty_id = '';

    public string $password = '';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function reviewers(): LengthAwarePaginator
    {
        return User::query()
            ->role([RoleName::Hod->value, RoleName::Dean->value])
            ->with(['department', 'faculty', 'roles'])
            ->latest()
            ->paginate(15);
    }

    /**
     * @return Collection<int, Department>
     */
    #[Computed]
    public function departments(): Collection
    {
        return Department::query()->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Faculty>
     */
    #[Computed]
    public function faculties(): Collection
    {
        return Faculty::query()->orderBy('name')->get();
    }

    public function startCreate(): void
    {
        $this->authorize('create', User::class);

        $this->reset(['editing_id', 'role', 'name', 'email', 'department_id', 'faculty_id', 'password']);
        $this->role = RoleName::Hod->value;
        $this->resetValidation();

        $this->modal('reviewer-form')->show();
    }

    public function startEdit(string $id): void
    {
        $reviewer = $this->findReviewer($id);
        $this->authorize('update', $reviewer);

        $this->editing_id = $reviewer->ulid;
        $this->role = $reviewer->hasRole(RoleName::Dean->value) ? RoleName::Dean->value : RoleName::Hod->value;
        $this->name = $reviewer->name;
        $this->email = $reviewer->email;
        $this->department_id = (string) $reviewer->department_id;
        $this->faculty_id = (string) $reviewer->faculty_id;
        $this->password = '';
        $this->resetValidation();

        $this->modal('reviewer-form')->show();
    }

    public function save(): void
    {
        $reviewer = $this->editing_id ? $this->findReviewer($this->editing_id) : null;

        $this->authorize($reviewer ? 'update' : 'create', $reviewer ?? User::class);

        $isHod = $this->role === RoleName::Hod->value;

        $validated = $this->validate([
            'role' => ['required', Rule::in([RoleName::Hod->value, RoleName::Dean->value])],
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::unique(User::class, 'email')->ignore($reviewer?->id),
            ],
            'department_id' => $isHod
                ? ['required', Rule::exists(Department::class, 'id'), $this->onlyActiveReviewerRule(RoleName::Hod, 'department_id', $reviewer)]
                : ['nullable'],
            'faculty_id' => $isHod
                ? ['nullable']
                : ['required', Rule::exists(Faculty::class, 'id'), $this->onlyActiveReviewerRule(RoleName::Dean, 'faculty_id', $reviewer)],
            'password' => $reviewer === null ? ['nullable', 'string', 'min:8', 'max:255'] : ['prohibited'],
        ]);

        $manualPassword = $reviewer === null && ($validated['password'] ?? '') !== '' ? $validated['password'] : null;

        $attributes = [
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'department_id' => $isHod ? $validated['department_id'] : null,
            'faculty_id' => $isHod ? null : $validated['faculty_id'],
        ];

        $isNew = false;

        if ($reviewer === null) {
            $reviewer = User::forceCreate(array_merge($attributes, [
                'password' => $manualPassword ?? Str::random(40),
                'has_password' => $manualPassword !== null,
                'status' => UserStatus::Active,
            ]));
            $isNew = true;
        } else {
            $emailChanged = strtolower($reviewer->email) !== $attributes['email'];
            $reviewer->update($attributes);

            if ($emailChanged) {
                app(EndStaffAccessOnEmailChange::class)->handle(auth()->user(), $reviewer);

                if ($reviewer->invitationStatus() === 'invited') {
                    $reviewer->forceFill(['invitation_token_hash' => null])->save();
                }
            }
        }

        $reviewer->syncRoles([$validated['role']]);

        if ($isNew) {
            app(InviteStaff::class)->handle(auth()->user(), $reviewer, passwordSet: $manualPassword !== null);
            $this->reset('password');
        }

        if (! $reviewer->isMailboxEligible() && SetMailboxAccess::hasAccessToClear($reviewer)) {
            app(SetMailboxAccess::class)->handle(auth()->user(), $reviewer, false);
        }

        unset($this->reviewers);
        $this->js("document.querySelector('dialog[data-modal=\"reviewer-form\"]')?.close()");
        $this->dispatch('modal-close', name: 'reviewer-form');
        Flux::toast(variant: 'success', text: $this->editing_id ? __('Account updated.') : __('Account created and invitation sent.'));
    }

    public function resendInvitation(string $id): void
    {
        $reviewer = $this->findReviewer($id);
        $this->authorize('update', $reviewer);

        if ($reviewer->invitationStatus() === null) {
            return;
        }

        app(InviteStaff::class)->handle(auth()->user(), $reviewer, resend: true);

        unset($this->reviewers);
        Flux::toast(variant: 'success', text: __('Invitation sent again. The old link no longer works.'));
    }

    public function suspend(string $id): void
    {
        $reviewer = $this->findReviewer($id);
        $this->authorize('suspend', $reviewer);

        $reviewer->update(['status' => UserStatus::Suspended]);

        if (SetMailboxAccess::hasAccessToClear($reviewer)) {
            app(SetMailboxAccess::class)->handle(auth()->user(), $reviewer, false);
        }

        unset($this->reviewers);
        Flux::toast(variant: 'success', text: __('Account suspended.'));
    }

    public function setMailbox(string $id, bool $enable, SetMailboxAccess $setMailboxAccess): void
    {
        $reviewer = $enable
            ? $this->findReviewer($id)
            : User::query()->where(fn ($query) => $query
                ->where('mailbox_enabled', true)
                ->orWhereHas('googleAccount'))->where('ulid', $id)->firstOrFail();
        $this->authorize('toggleMailbox', [$reviewer, $enable]);

        $revoked = $setMailboxAccess->handle(auth()->user(), $reviewer, $enable);

        unset($this->reviewers);

        if ($enable) {
            Flux::toast(variant: 'success', text: __('Mailbox enabled.'));
        } elseif ($revoked) {
            Flux::toast(variant: 'success', text: __('Mailbox disabled. Gmail access was revoked and deleted.'));
        } else {
            Flux::toast(variant: 'warning', text: __('Mailbox disabled and the token deleted, but Google did not confirm the revocation. Remove the portal from that Google account\'s permissions.'));
        }
    }

    public function reactivate(string $id): void
    {
        $reviewer = $this->findReviewer($id);
        $this->authorize('reactivate', $reviewer);

        $isHod = $reviewer->hasRole(RoleName::Hod->value);
        $takenBy = $isHod
            ? User::activeHodForDepartment((int) $reviewer->department_id)
            : User::activeDeanForFaculty($reviewer->faculty_id);

        if ($takenBy !== null) {
            Flux::toast(variant: 'danger', text: $isHod
                ? __(':name is already the active HOD of this department. Suspend them first.', ['name' => $takenBy->name])
                : __(':name is already the active Dean of this faculty. Suspend them first.', ['name' => $takenBy->name]));

            return;
        }

        $reviewer->update(['status' => UserStatus::Active]);

        unset($this->reviewers);
        Flux::toast(variant: 'success', text: __('Account reactivated.'));
    }

    /**
     * Fails when another active HOD (or Dean) already holds this
     * department (or faculty).
     */
    private function onlyActiveReviewerRule(RoleName $role, string $column, ?User $reviewer): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($role, $column, $reviewer) {
            $taken = User::query()
                ->role($role->value)
                ->where($column, $value)
                ->where('status', UserStatus::Active)
                ->when($reviewer !== null, fn ($query) => $query->whereKeyNot($reviewer->id))
                ->exists();

            if ($taken) {
                $fail($role === RoleName::Hod
                    ? __('This department already has an active HOD.')
                    : __('This faculty already has an active Dean.'));
            }
        };
    }

    public function delete(string $id): void
    {
        $reviewer = $this->findReviewer($id);
        $this->authorize('delete', $reviewer);

        try {
            app(DeleteStaffAccount::class)->handle(auth()->user(), $reviewer);
        } catch (ValidationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->validator->errors()->first('delete'));

            return;
        }

        unset($this->reviewers);
        Flux::toast(variant: 'success', text: __('Account deleted.'));
    }

    private function findReviewer(string $id): User
    {
        return User::query()->role([RoleName::Hod->value, RoleName::Dean->value])->where('ulid', $id)->firstOrFail();
    }

    public function render(): View
    {
        return view('livewire.super-admin.reviewers.index');
    }
}
