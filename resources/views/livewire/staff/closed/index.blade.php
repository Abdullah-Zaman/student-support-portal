@php
    $isRecent = $this->isRecentTab;
    $applications = $isRecent ? $this->recent : $this->archive;
    $tabClass = fn (bool $active) => 'inline-flex min-h-11 cursor-pointer items-center border-b-2 px-4 text-sm font-semibold '.($active ? 'border-plum text-plum-dark' : 'border-transparent text-muted hover:text-ink');
@endphp

<div class="flex flex-col gap-6 py-7">
    <x-page-header :title="__('Closed')" :subtitle="__('Resolved, closed and rejected applications. Nothing is deleted; this only decides where they are listed.')" />

    <div class="flex gap-1 border-b border-border" role="tablist" aria-label="{{ __('Closed applications') }}">
        <button type="button" role="tab" aria-selected="{{ $isRecent ? 'true' : 'false' }}" wire:click="$set('tab', 'recent')" class="{{ $tabClass($isRecent) }}" data-test="tab-recent">
            {{ __('Recently closed') }}
        </button>
        <button type="button" role="tab" aria-selected="{{ $isRecent ? 'false' : 'true' }}" wire:click="$set('tab', 'archive')" class="{{ $tabClass(! $isRecent) }}" data-test="tab-archive">
            {{ __('Archive') }}
        </button>
    </div>

    @unless ($isRecent)
        <div class="flex flex-wrap items-end gap-4 rounded-[14px] border border-border bg-white px-6 py-5">
            <div class="flex min-w-0 flex-[2_1_240px] flex-col gap-1">
                <flux:input wire:model.live.debounce.300ms="search" type="search" icon="magnifying-glass" :label="__('Search')" :placeholder="__('Search by name or reg no, e.g. F22-171')" />
                <p class="m-0 mt-1 text-xs text-subtle">{{ __('Tip: F22-171 is enough. Capital or small letters both work.') }}</p>
            </div>

            <div class="flex min-w-0 flex-1 basis-40 flex-col gap-1">
                <flux:select wire:model.live="status" :label="__('Final status')">
                    <flux:select.option value="">{{ __('All') }}</flux:select.option>
                    @foreach ($this->statuses as $value => $label)
                        <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="flex min-w-0 flex-1 basis-40 flex-col gap-1">
                <flux:select wire:model.live="category_id" :label="__('Category')">
                    <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
                    @foreach ($this->categories as $category)
                        <flux:select.option :value="$category->id">{{ $category->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <div class="flex min-w-0 flex-1 basis-36 flex-col gap-1">
                <flux:input wire:model.live="date_from" type="date" :label="__('Finished from')" />
            </div>

            <div class="flex min-w-0 flex-1 basis-36 flex-col gap-1">
                <flux:input wire:model.live="date_to" type="date" :label="__('Finished to')" />
            </div>

            @if ($this->hasActiveFilters)
                <flux:button variant="ghost" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
            @endif
        </div>
    @endunless

    @if ($applications->isEmpty())
        <x-empty-state
            icon="archive-box"
            :title="$isRecent ? __('Nothing recently closed') : __('No applications found')"
            :description="$isRecent ? __('Finished applications appear here for a few days. Older ones are in the Archive.') : ($this->hasActiveFilters ? __('Try a different search or filter.') : __('No application has been finished yet.'))"
        />
    @else
        <x-panel :title="$isRecent ? __('Recently closed') : __('Archive')">
            <div class="overflow-x-auto">
                <table class="w-full {{ $isRecent ? 'min-w-[980px]' : 'min-w-[820px]' }} border-collapse text-sm">
                    <thead>
                        <tr class="text-left text-xs tracking-[0.06em] text-subtle uppercase">
                            <th class="px-[22px] py-3 font-semibold">{{ __('Application') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Student') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Final status') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Finished') }}</th>
                            @if ($isRecent)
                                <th class="px-3 py-3 font-semibold">{{ __('Visible until') }}</th>
                                <th class="px-[22px] py-3 font-semibold">{{ __('Keep visible') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($applications as $application)
                            <tr class="border-t border-border-soft transition-colors hover:bg-[#FAF8F9]" wire:key="closed-{{ $tab }}-{{ $application->id }}" data-test="closed-row">
                                <td class="px-[22px] py-3.5">
                                    <a href="{{ route($this->routePrefix().'applications.show', $application) }}" wire:navigate class="flex flex-col gap-0.5 no-underline">
                                        <span class="font-semibold text-ink">{{ $application->subject }}</span>
                                        <span class="text-[13px] text-subtle tabular-nums">{{ $application->application_no }} &middot; {{ $application->category->name }}</span>
                                    </a>
                                </td>
                                <td class="px-3 py-3.5">
                                    <div class="flex flex-col gap-0.5">
                                        <span class="font-medium text-ink">{{ $application->student->user->name }}</span>
                                        <span class="text-[13px] text-subtle tabular-nums">{{ $application->student->registration_no }}</span>
                                    </div>
                                </td>
                                <td class="px-3 py-3.5"><x-status-badge :status="$application->status" /></td>
                                <td class="px-3 py-3.5 whitespace-nowrap text-ink-soft">{{ $application->finished_at?->format('j M Y, g:i A') }}</td>
                                @if ($isRecent)
                                    <td class="px-3 py-3.5 whitespace-nowrap text-ink-soft">{{ $application->visible_until?->format('j M Y, g:i A') }}</td>
                                    <td class="px-[22px] py-3.5">
                                        <label class="sr-only" for="keep-visible-{{ $application->id }}">{{ __('Keep :number visible for', ['number' => $application->application_no]) }}</label>
                                        <select
                                            id="keep-visible-{{ $application->id }}"
                                            x-on:change="if ($event.target.value) { $wire.chooseKeepVisible({{ $application->id }}, $event.target.value); $event.target.value = '' }"
                                            class="min-h-11 rounded-lg border border-border-input bg-white px-3 text-sm text-ink-soft"
                                            data-test="keep-visible-select"
                                        >
                                            <option value="">{{ __('Keep visible…') }}</option>
                                            @foreach ($this->periods as $period)
                                                <option value="{{ $period->value }}">{{ $period->label() }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($applications->hasPages())
                <div class="border-t border-border-soft px-[22px] py-4">{{ $applications->links() }}</div>
            @endif
        </x-panel>
    @endif

    <flux:modal name="confirm-keep-visible" class="md:w-96">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Keep visible?') }}</flux:heading>
                <flux:subheading>
                    @if ($this->pendingApplication && \App\Enums\ClosedVisibilityPeriod::tryFrom($pendingPeriod))
                        {{ \App\Enums\ClosedVisibilityPeriod::from($pendingPeriod) === \App\Enums\ClosedVisibilityPeriod::Default
                            ? __(':number goes back to the default period on your Recently closed list.', ['number' => $this->pendingApplication->application_no])
                            : __(':number stays on your Recently closed list for :period from now. Other staff are not affected.', ['number' => $this->pendingApplication->application_no, 'period' => \App\Enums\ClosedVisibilityPeriod::from($pendingPeriod)->label()]) }}
                    @endif
                </flux:subheading>
            </div>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" wire:click="saveKeepVisible">{{ __('Save') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
