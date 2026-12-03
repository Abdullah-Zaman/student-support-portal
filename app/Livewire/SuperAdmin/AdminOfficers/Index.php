<?php

namespace App\Livewire\SuperAdmin\AdminOfficers;

use App\Actions\Mailbox\EndStaffAccessOnEmailChange;
use App\Actions\Staff\DeleteStaffAccount;
use App\Actions\Staff\InviteStaff;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\User;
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

#[Title('Admin Officers')]
class Index extends Component
{
    use WithPagination;

    public ?string $editing_id = null;

    public string $name = '';

    public string $email = '';

    public string $department_id = '';

    public string $password = '';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function admins(): LengthAwarePaginator
    {
        return User::query()
            ->role(RoleName::AdminOfficer->value)
            ->with('department')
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

    public function startCreate(): void
    {
        $this->authorize('create', User::class);

        $this->reset(['editing_id', 'name', 'email', 'department_id', 'password']);
        $this->resetValidation();

        $this->modal('admin-officer-form')->show();
    }

    public function startEdit(string $id): void
    {
        $admin = $this->findAdmin($id);
        $this->authorize('update', $admin);

        $this->editing_id = $admin->ulid;
        $this->name = $admin->name;
        $this->email = $admin->email;
        $this->department_id = (string) $admin->department_id;
        $this->password = '';
        $this->resetValidation();

        $this->modal('admin-officer-form')->show();
    }

    public function save(): void
    {
        $admin = $this->editing_id ? $this->findAdmin($this->editing_id) : null;

        $this->authorize($admin ? 'update' : 'create', $admin ?? User::class);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::unique(User::class, 'email')->ignore($admin?->id),
            ],
            'department_id' => ['required', Rule::exists(Department::class, 'id')],
            'password' => $admin === null ? ['nullable', 'string', 'min:8', 'max:255'] : ['prohibited'],
        ]);

        $manualPassword = $admin === null && ($validated['password'] ?? '') !== '' ? $validated['password'] : null;

        $attributes = [
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'department_id' => $validated['department_id'],
        ];

        if ($admin === null) {
            $admin = User::forceCreate(array_merge($attributes, [
                'password' => $manualPassword ?? Str::random(40),
                'has_password' => $manualPassword !== null,
                'status' => UserStatus::Active,
            ]));
            $admin->assignRole(RoleName::AdminOfficer->value);
            app(InviteStaff::class)->handle(auth()->user(), $admin, passwordSet: $manualPassword !== null);
            $this->reset('password');
        } else {
            $emailChanged = strtolower($admin->email) !== $attributes['email'];
            $admin->update($attributes);

            if ($emailChanged) {
                app(EndStaffAccessOnEmailChange::class)->handle(auth()->user(), $admin);

                if ($admin->invitationStatus() === 'invited') {
                    $admin->forceFill(['invitation_token_hash' => null])->save();
                }
            }
        }

        unset($this->admins);
        $this->js("document.querySelector('dialog[data-modal=\"admin-officer-form\"]')?.close()");
        $this->dispatch('modal-close', name: 'admin-officer-form');
        Flux::toast(variant: 'success', text: $this->editing_id ? __('Admin Officer updated.') : __('Admin Officer created and invitation sent.'));
    }

    public function resendInvitation(string $id): void
    {
        $admin = $this->findAdmin($id);
        $this->authorize('update', $admin);

        if ($admin->invitationStatus() === null) {
            return;
        }

        app(InviteStaff::class)->handle(auth()->user(), $admin, resend: true);

        unset($this->admins);
        Flux::toast(variant: 'success', text: __('Invitation sent again. The old link no longer works.'));
    }

    public function suspend(string $id): void
    {
        $admin = $this->findAdmin($id);
        $this->authorize('suspend', $admin);

        $admin->update(['status' => UserStatus::Suspended]);

        unset($this->admins);
        Flux::toast(variant: 'success', text: __('Admin Officer suspended.'));
    }

    public function reactivate(string $id): void
    {
        $admin = $this->findAdmin($id);
        $this->authorize('reactivate', $admin);

        $admin->update(['status' => UserStatus::Active]);

        unset($this->admins);
        Flux::toast(variant: 'success', text: __('Admin Officer reactivated.'));
    }

    public function delete(string $id): void
    {
        $admin = $this->findAdmin($id);
        $this->authorize('delete', $admin);

        try {
            app(DeleteStaffAccount::class)->handle(auth()->user(), $admin);
        } catch (ValidationException $exception) {
            Flux::toast(variant: 'danger', text: $exception->validator->errors()->first('delete'));

            return;
        }

        unset($this->admins);
        Flux::toast(variant: 'success', text: __('Admin Officer deleted.'));
    }

    private function findAdmin(string $id): User
    {
        return User::query()->role(RoleName::AdminOfficer->value)->where('ulid', $id)->firstOrFail();
    }

    public function render(): View
    {
        return view('livewire.super-admin.admin-officers.index');
    }
}
