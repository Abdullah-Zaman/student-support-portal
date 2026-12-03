<div class="flex flex-col gap-6 py-7">
    <x-page-header :title="__('HODs & Deans')" :subtitle="__('One active HOD per department and one active Dean per faculty.')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="startCreate">{{ __('New HOD or Dean') }}</flux:button>
        </x-slot:actions>
    </x-page-header>

    @if ($this->reviewers->isEmpty())
        <x-empty-state icon="user-group" :title="__('No HODs or Deans yet')" :description="__('Create an HOD or Dean account so applications can be forwarded to them.')" />
    @else
        <x-panel :title="__('HODs & Deans')">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] border-collapse text-sm">
                    <thead>
                        <tr class="text-left text-xs tracking-[0.06em] text-subtle uppercase">
                            <th class="px-[22px] py-3 font-semibold">{{ __('Name') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Role') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Department / faculty') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Status') }}</th>
                            <th class="px-[22px] py-3 font-semibold"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->reviewers as $reviewer)
                            @php
                                $isDean = $reviewer->hasRole(\App\Enums\RoleName::Dean->value);
                            @endphp
                            <tr class="border-t border-border-soft transition-colors hover:bg-[#FAF8F9]" wire:key="reviewer-{{ $reviewer->id }}">
                                <td class="px-[22px] py-3.5">
                                    <span class="flex flex-wrap items-center gap-2 font-semibold text-ink">{{ $reviewer->name }} @if ($reviewer->is_test)<x-test-badge />@endif</span>
                                    <span class="block text-[13px] text-subtle">{{ $reviewer->email }}</span>
                                </td>
                                <td class="px-3 py-3.5">
                                    <flux:badge :color="$isDean ? 'blue' : 'purple'" size="sm">{{ $isDean ? __('Dean') : __('HOD') }}</flux:badge>
                                </td>
                                <td class="px-3 py-3.5 text-ink-soft">{{ $isDean ? $reviewer->faculty?->name : $reviewer->department?->name }}</td>
                                <td class="px-3 py-3.5">
                                    @if ($reviewer->invitationStatus() === 'invited')
                                        <flux:badge color="amber" size="sm">{{ __('Invited') }}</flux:badge>
                                    @elseif ($reviewer->invitationStatus() === 'expired')
                                        <flux:badge color="red" size="sm">{{ __('Invite expired') }}</flux:badge>
                                    @else
                                        <flux:badge :color="$reviewer->status->value === 'active' ? 'green' : 'red'" size="sm">
                                            {{ \Illuminate\Support\Str::headline($reviewer->status->value) }}
                                        </flux:badge>
                                    @endif
                                </td>
                                <td class="px-[22px] py-3.5 text-right">
                                    <div class="flex justify-end gap-2">
                                        <flux:button variant="ghost" size="sm" wire:click="startEdit('{{ $reviewer->ulid }}')">{{ __('Edit') }}</flux:button>

                                        @if ($reviewer->invitationStatus() !== null)
                                            <flux:button variant="ghost" size="sm" wire:click="resendInvitation('{{ $reviewer->ulid }}')">{{ __('Resend invitation') }}</flux:button>
                                        @endif

                                        @if ($reviewer->mailbox_enabled)
                                            <x-confirm-modal
                                                :name="'confirm-disable-mailbox-'.$reviewer->id"
                                                :heading="__('Turn off the mailbox?')"
                                                :text="__('Their Gmail access is revoked at Google and deleted from the portal.')"
                                                :confirmLabel="__('Turn off')"
                                                variant="danger"
                                                :confirmAction="'setMailbox(\''.$reviewer->ulid.'\', false)'"
                                            >
                                                <x-slot:trigger>
                                                    <flux:button variant="ghost" size="sm">{{ __('Mailbox: on') }}</flux:button>
                                                </x-slot:trigger>
                                            </x-confirm-modal>
                                        @elseif ($reviewer->isMailboxEligible())
                                            <x-confirm-modal
                                                :name="'confirm-enable-mailbox-'.$reviewer->id"
                                                :heading="__('Turn on the mailbox?')"
                                                :confirmLabel="__('Turn on')"
                                                variant="primary"
                                                :confirmAction="'setMailbox(\''.$reviewer->ulid.'\', true)'"
                                            >
                                                <x-slot:trigger>
                                                    <flux:button variant="ghost" size="sm">{{ __('Mailbox: off') }}</flux:button>
                                                </x-slot:trigger>
                                            </x-confirm-modal>
                                        @endif

                                        @if ($reviewer->status->value === 'suspended')
                                            <x-confirm-modal
                                                :name="'confirm-reactivate-reviewer-'.$reviewer->id"
                                                :heading="__('Reactivate this account?')"
                                                :confirmLabel="__('Reactivate')"
                                                variant="primary"
                                                :confirmAction="'reactivate(\''.$reviewer->ulid.'\')'"
                                            >
                                                <x-slot:trigger>
                                                    <flux:button variant="ghost" size="sm">{{ __('Reactivate') }}</flux:button>
                                                </x-slot:trigger>
                                            </x-confirm-modal>
                                        @else
                                            <x-confirm-modal
                                                :name="'confirm-suspend-reviewer-'.$reviewer->id"
                                                :heading="__('Suspend this account?')"
                                                :text="__('They will be logged out immediately. Applications can no longer be forwarded to them.')"
                                                :confirmLabel="__('Suspend')"
                                                variant="danger"
                                                :confirmAction="'suspend(\''.$reviewer->ulid.'\')'"
                                            >
                                                <x-slot:trigger>
                                                    <flux:button variant="ghost" size="sm">{{ __('Suspend') }}</flux:button>
                                                </x-slot:trigger>
                                            </x-confirm-modal>
                                        @endif
                                        @can('delete', $reviewer)
                                            <x-confirm-modal
                                                :name="'confirm-delete-reviewer-'.$reviewer->id"
                                                :heading="__('Are you sure you want to permanently delete this account?')"
                                                :text="__('Their Gmail connection and sessions are removed. This cannot be undone. Accounts with activity in the portal cannot be deleted; suspend them instead.')"
                                                :confirmLabel="__('Delete')"
                                                variant="danger"
                                                :confirmAction="'delete(\''.$reviewer->ulid.'\')'"
                                            >
                                                <x-slot:trigger>
                                                    <flux:button variant="ghost" size="sm">{{ __('Delete') }}</flux:button>
                                                </x-slot:trigger>
                                            </x-confirm-modal>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>

        <div>
            {{ $this->reviewers->links() }}
        </div>
    @endif

    <flux:modal name="reviewer-form" class="md:w-[28rem]">
        <div class="flex flex-col gap-5">
            <flux:heading size="lg">{{ $editing_id ? __('Edit account') : __('New HOD or Dean') }}</flux:heading>

            <flux:radio.group wire:model.live="role" :label="__('Role')" variant="segmented">
                <flux:radio :value="\App\Enums\RoleName::Hod->value" :label="__('HOD')" />
                <flux:radio :value="\App\Enums\RoleName::Dean->value" :label="__('Dean')" />
            </flux:radio.group>

            <flux:input wire:model="name" autocomplete="off" :label="__('Full name')" />
            <flux:input type="email" wire:model="email" autocomplete="off" :label="__('Email')" />

            @if ($role === \App\Enums\RoleName::Dean->value)
                <flux:select wire:model="faculty_id" :label="__('Faculty')">
                    <flux:select.option value="">{{ __('Select a faculty') }}</flux:select.option>
                    @foreach ($this->faculties as $faculty)
                        <flux:select.option :value="(string) $faculty->id">{{ $faculty->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @else
                <flux:select wire:model="department_id" :label="__('Department')">
                    <flux:select.option value="">{{ __('Select a department') }}</flux:select.option>
                    @foreach ($this->departments as $department)
                        <flux:select.option :value="(string) $department->id">{{ $department->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            @unless ($editing_id)
                <flux:input type="password" wire:model="password" viewable autocomplete="new-password" :label="__('Password (optional)')" :description="__('Leave empty to email them a one-time link (valid 72 hours) to set their own password. If you set one, the email only says a password has been set; share it with them yourself. Minimum 8 characters.')" />
            @endunless

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" wire:click="save">{{ $editing_id ? __('Save') : __('Send invitation') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
