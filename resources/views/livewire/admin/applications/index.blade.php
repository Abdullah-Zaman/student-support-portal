@php
    $routePrefix = $this->isSuperAdmin ? 'super-admin.' : 'admin.';
@endphp

<div class="flex flex-col gap-6 py-7">
    <x-page-header :title="__('Applications')" :subtitle="$this->isSuperAdmin ? __('Every application across all departments.') : __('Every application submitted to your department.')" />

    <div class="flex flex-col gap-4 rounded-[14px] border border-border bg-white px-6 py-5">
        <div class="flex flex-wrap items-start gap-4">
            <div class="flex min-w-0 flex-1 basis-64 flex-col gap-1">
                <flux:input wire:model.live.debounce.400ms="search" :label="__('Search')" icon="magnifying-glass" :placeholder="__('Search by name or reg no, e.g. F22-171')" />
            </div>

            @if ($this->isSuperAdmin)
                <div class="flex min-w-0 flex-1 basis-48 flex-col gap-1">
                    <flux:select wire:model.live="department_id" :label="__('Department')">
                        <flux:select.option value="">{{ __('All departments') }}</flux:select.option>
                        @foreach ($this->departments as $department)
                            <flux:select.option :value="(string) $department->id">{{ $department->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            @endif

            <div class="flex min-w-0 flex-1 basis-40 flex-col gap-1">
                <flux:select wire:model.live="status" :label="__('Status')">
                    <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
                    @foreach ($this->statuses as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="flex min-w-0 flex-1 basis-40 flex-col gap-1">
                <flux:select wire:model.live="priority" :label="__('Priority')">
                    <flux:select.option value="">{{ __('All priorities') }}</flux:select.option>
                    @foreach ($this->priorities as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="flex min-w-0 flex-1 basis-48 flex-col gap-1">
                <flux:select wire:model.live="category_id" :label="__('Category')">
                    <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
                    @foreach ($this->categories as $category)
                        <flux:select.option :value="(string) $category->id">{{ $category->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="flex min-w-0 flex-1 basis-40 flex-col gap-1">
                <flux:select wire:model.live="forwarded" :label="__('Forwarded')">
                    <flux:select.option value="">{{ __('All applications') }}</flux:select.option>
                    <flux:select.option value="any">{{ __('Any forward') }}</flux:select.option>
                    @foreach (\App\Enums\ForwardTarget::allowedFrom(\App\Enums\RoleName::AdminOfficer) as $target)
                        <flux:select.option :value="$target->value">{{ __($target->badgeLabel()) }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="flex min-w-0 flex-1 basis-28 flex-col gap-1">
                <flux:select wire:model.live="semester" :label="__('Semester')">
                    <flux:select.option value="">{{ __('All') }}</flux:select.option>
                    @foreach (range(1, 8) as $semester)
                        <flux:select.option :value="(string) $semester">{{ $semester }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        <div class="flex flex-wrap items-start gap-4">
            <x-student-profile-filters :programs="$this->programs" :batches="$this->batches" />

            <div class="flex min-w-0 flex-1 basis-40 flex-col gap-1">
                <flux:input type="date" wire:model.live="date_from" :label="__('From')" />
            </div>
            <div class="flex min-w-0 flex-1 basis-40 flex-col gap-1">
                <flux:input type="date" wire:model.live="date_to" :label="__('To')" />
            </div>

            @if ($this->hasActiveFilters)
                <flux:button variant="ghost" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
            @endif
        </div>
    </div>

    @if ($bulkBatchId !== '')
        <div wire:poll.2s="checkBulkResult" class="sr-only" aria-live="polite">{{ __('Working on your bulk action...') }}</div>
    @endif

    @if ($this->applications->isEmpty())
        <x-empty-state icon="inbox" :title="__('No applications found')" :description="__('Try a different search or filter.')" />
    @else
        @if ($this->canBulkAct)
            <div class="flex flex-wrap items-center gap-3 rounded-[14px] border border-border bg-white px-6 py-3" data-test="bulk-bar">
                <flux:button size="sm" variant="ghost" wire:click="selectPage" data-test="select-page">{{ __('Select all on this page') }}</flux:button>

                @if (count($selected) > 0)
                    <span class="text-sm font-medium text-ink" data-test="bulk-count">{{ trans_choice(':count selected|:count selected', count($selected), ['count' => count($selected)]) }}</span>
                    <flux:button size="sm" variant="ghost" wire:click="clearSelection">{{ __('Clear') }}</flux:button>
                    <flux:spacer />
                    <flux:modal.trigger name="bulk-status"><flux:button size="sm">{{ __('Change status') }}</flux:button></flux:modal.trigger>
                    <flux:modal.trigger name="bulk-priority"><flux:button size="sm">{{ __('Set priority') }}</flux:button></flux:modal.trigger>
                    <flux:modal.trigger name="bulk-forward"><flux:button size="sm" variant="primary" icon="arrow-uturn-right">{{ __('Forward') }}</flux:button></flux:modal.trigger>
                @else
                    <span class="text-sm text-subtle">{{ __('Tick applications to change their status, priority or forward them (up to :max at once).', ['max' => \App\Jobs\RunBulkApplicationAction::MAX_APPLICATIONS]) }}</span>
                @endif
            </div>

            <flux:modal name="bulk-status" class="md:w-96">
                <div class="space-y-6">
                    <div>
                        <flux:heading size="lg">{{ __('Change status?') }}</flux:heading>
                        <flux:subheading>{{ __('This changes :count applications and notifies each student.', ['count' => count($selected)]) }}</flux:subheading>
                    </div>
                    <flux:select wire:model="bulk_status" :label="__('New status')">
                        <flux:select.option value="">{{ __('Choose a status') }}</flux:select.option>
                        @foreach (\App\Jobs\RunBulkApplicationAction::SELECTABLE_STATUSES as $value)
                            <flux:select.option :value="$value">{{ $this->statuses[$value] }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="bulk_status" />
                    <div class="flex gap-2">
                        <flux:spacer />
                        <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                        <flux:button variant="primary" wire:click="bulkChangeStatus" wire:loading.attr="disabled" wire:target="bulkChangeStatus">{{ __('Change status') }}</flux:button>
                    </div>
                </div>
            </flux:modal>

            <flux:modal name="bulk-priority" class="md:w-96">
                <div class="space-y-6">
                    <div>
                        <flux:heading size="lg">{{ __('Set priority?') }}</flux:heading>
                        <flux:subheading>{{ __('This changes :count applications.', ['count' => count($selected)]) }}</flux:subheading>
                    </div>
                    <flux:select wire:model="bulk_priority" :label="__('New priority')">
                        <flux:select.option value="">{{ __('Choose a priority') }}</flux:select.option>
                        @foreach ($this->priorities as $value => $label)
                            <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="bulk_priority" />
                    <div class="flex gap-2">
                        <flux:spacer />
                        <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                        <flux:button variant="primary" wire:click="bulkSetPriority" wire:loading.attr="disabled" wire:target="bulkSetPriority">{{ __('Set priority') }}</flux:button>
                    </div>
                </div>
            </flux:modal>

            <flux:modal name="bulk-forward" class="md:w-[28rem]">
                <div class="space-y-6">
                    <div>
                        <flux:heading size="lg">{{ __('Forward :count applications?', ['count' => count($selected)]) }}</flux:heading>
                        <flux:subheading>{{ __('Each application is sent as its own email thread with the same note. Students only see where it was forwarded, never your note.') }}</flux:subheading>
                    </div>
                    <flux:select wire:model="bulk_recipient" :label="__('Forward to')">
                        <flux:select.option value="">{{ __('Choose an office or person') }}</flux:select.option>
                        @foreach ($this->bulkRecipients as $recipient)
                            <flux:select.option :value="$recipient['token']" :disabled="$recipient['unavailable']">{{ $recipient['label'] }}{{ $recipient['unavailable'] ? ' ('.__('unavailable').')' : '' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="bulk_recipient" />
                    <flux:textarea wire:model="bulk_note" :label="__('Note (optional)')" rows="3" maxlength="1000" :placeholder="__('Why you are forwarding them and what you need.')" />
                    <flux:error name="bulk_note" />
                    <div class="flex gap-2">
                        <flux:spacer />
                        <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                        <flux:button variant="primary" wire:click="bulkForward" wire:loading.attr="disabled" wire:target="bulkForward">{{ __('Forward') }}</flux:button>
                    </div>
                </div>
            </flux:modal>
        @endif

        <x-panel :title="__('Applications')">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] border-collapse text-sm">
                    <thead>
                        <tr class="text-left text-xs tracking-[0.06em] text-subtle uppercase">
                            @if ($this->canBulkAct)
                                <th class="w-10 py-3 pr-0 pl-[22px]"><span class="sr-only">{{ __('Select') }}</span></th>
                            @endif
                            <th class="px-[22px] py-3 font-semibold">{{ __('Application') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Student') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Sem.') }}</th>
                            <th class="px-3 py-3 font-semibold">
                                <button type="button" wire:click="sortBy('priority')" class="flex items-center gap-1 font-semibold uppercase">
                                    {{ __('Priority') }}
                                    @if ($sort === 'priority')
                                        <flux:icon :icon="$direction === 'asc' ? 'chevron-up' : 'chevron-down'" variant="micro" />
                                    @endif
                                </button>
                            </th>
                            <th class="px-3 py-3 font-semibold">{{ __('Status') }}</th>
                            <th class="px-3 py-3 font-semibold">
                                <button type="button" wire:click="sortBy('created_at')" class="flex items-center gap-1 font-semibold uppercase">
                                    {{ __('Submitted') }}
                                    @if ($sort === 'created_at')
                                        <flux:icon :icon="$direction === 'asc' ? 'chevron-up' : 'chevron-down'" variant="micro" />
                                    @endif
                                </button>
                            </th>
                            <th class="px-[22px] py-3 font-semibold"><span class="sr-only">{{ __('Action') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->applications as $application)
                            <tr class="border-t border-border-soft transition-colors hover:bg-[#FAF8F9]" wire:key="application-{{ $application->id }}">
                                @if ($this->canBulkAct)
                                    <td class="w-10 py-3.5 pr-0 pl-[22px]">
                                        <flux:checkbox wire:model.live="selected" value="{{ $application->id }}" :aria-label="__('Select :number', ['number' => $application->application_no])" />
                                    </td>
                                @endif
                                <td class="px-[22px] py-3.5">
                                    <a href="{{ route($routePrefix.'applications.show', $application) }}" wire:navigate class="flex flex-col gap-0.5 no-underline">
                                        <span class="flex items-center gap-2">
                                            <span class="font-semibold text-ink">{{ $application->subject }}</span>
                                            @if ($application->unreadStudentResponses->isNotEmpty())
                                                <flux:badge color="amber" size="sm">{{ __('New response') }}</flux:badge>
                                            @endif
                                        </span>
                                        <span class="text-[13px] text-subtle tabular-nums">{{ $application->application_no }} &middot; {{ $application->category->name }}</span>
                                    </a>
                                </td>
                                <td class="px-3 py-3.5">
                                    <div class="flex items-center gap-2.5">
                                        <x-avatar :user="$application->student->user" size="sm" class="!bg-[#F3E8FF] !text-[#744F6A]" />
                                        <div class="flex min-w-0 flex-col gap-0.5">
                                            <span class="font-medium text-ink">{{ $application->student->user->name }}</span>
                                            <span class="text-[13px] text-subtle tabular-nums">{{ $application->student->registration_no }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-3 py-3.5 tabular-nums text-ink-soft">{{ $application->semester_at_submission }}</td>
                                <td class="px-3 py-3.5"><x-priority-badge :priority="$application->priority" /></td>
                                <td class="px-3 py-3.5">
                                    <div class="flex flex-col items-start gap-1">
                                        <x-status-badge :status="$application->status" />
                                        @php($adminCorrespondence = $application->latestAdminCorrespondence)
                                        <x-correspondence-badge :message="$adminCorrespondence" />
                                        @if (! $adminCorrespondence || ($application->forwarded_to && \App\Enums\CorrespondenceParty::fromForwardTarget($application->forwarded_to) !== $adminCorrespondence->counterpartOf(\App\Enums\CorrespondenceParty::AdminOfficer)))
                                            <x-forwarded-badge :target="$application->forwarded_to" />
                                        @endif
                                    </div>
                                </td>
                                <td class="px-3 py-3.5 whitespace-nowrap text-ink-soft">{{ $application->created_at->format('j M, g:i A') }}</td>
                                <td class="px-[22px] py-3.5 text-right">
                                    <flux:button :href="route($routePrefix.'applications.show', $application)" variant="ghost" size="sm" wire:navigate>{{ __('Open') }}</flux:button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>

        <div>
            {{ $this->applications->links() }}
        </div>
    @endif
</div>
