@php
    $routePrefix = $this->isSuperAdmin ? 'super-admin.' : 'admin.';
@endphp

<div class="flex flex-col gap-6 py-7">
    <x-page-header :title="__('Email Log')" :subtitle="$this->isSuperAdmin ? __('Every student who was emailed, across all departments, and whether the emails were delivered.') : __('Every student of your department who was emailed in the last 90 days, and whether the emails were delivered.')" />

    <section aria-label="{{ __('Email totals') }}" class="grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-3.5">
        <x-stat-tile :label="__('Total')" icon="envelope" :value="$this->counts['all']" />
        <x-stat-tile :label="__('Sent')" icon="check-circle" :value="$this->counts['sent']" />
        <x-stat-tile :label="__('Failed')" icon="exclamation-triangle" :value="$this->counts['failed']" :urgent="$this->counts['failed'] > 0" />
        <x-stat-tile :label="__('Queued')" icon="clock" :value="$this->counts['queued']" />
    </section>

    <div class="flex flex-col gap-4 rounded-[14px] border border-border bg-white px-6 py-5">
        <flux:input wire:model.live.debounce.400ms="search" :label="__('Search')" icon="magnifying-glass" :placeholder="__('Search by student name or registration number')" />

        <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('Show students with') }}">
            @foreach ([
                '' => [__('All'), $this->studentCounts['all']],
                'sent' => [__('Sent'), $this->studentCounts['sent']],
                'failed' => [__('Failed'), $this->studentCounts['failed']],
                'queued' => [__('Queued'), $this->studentCounts['queued']],
            ] as $value => [$label, $count])
                <button
                    type="button"
                    wire:click="filterByStatus('{{ $value }}')"
                    aria-pressed="{{ $status === (string) $value ? 'true' : 'false' }}"
                    data-test="email-log-filter-{{ $value === '' ? 'all' : $value }}"
                    @class([
                        'inline-flex h-9 items-center gap-2 rounded-full border px-4 text-sm font-semibold transition-colors',
                        'border-plum bg-plum text-white' => $status === (string) $value,
                        'border-border bg-white text-ink-soft hover:bg-[#FAF8F9]' => $status !== (string) $value,
                    ])
                >
                    {{ $label }}
                    <span class="tabular-nums opacity-80">{{ $count }}</span>
                </button>
            @endforeach
        </div>
    </div>

    @if ($this->students->isEmpty())
        <x-empty-state icon="envelope" :title="__('No students found')" :description="__('Students who are emailed will appear here.')" />
    @else
        <x-panel :title="__('Students')">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] border-collapse text-sm">
                    <thead>
                        <tr class="text-left text-xs tracking-[0.06em] text-subtle uppercase">
                            <th class="px-[22px] py-3 font-semibold">{{ __('Student') }}</th>
                            @if ($this->isSuperAdmin)
                                <th class="px-3 py-3 font-semibold">{{ __('Department') }}</th>
                            @endif
                            <th class="px-3 py-3 font-semibold">{{ __('Emails') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Delivery') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Last email') }}</th>
                            <th class="px-[22px] py-3 font-semibold"><span class="sr-only">{{ __('Action') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->students as $row)
                            @php
                                $detailUrl = $row->user->student ? route($routePrefix.'email-log.show', $row->user->student) : null;
                            @endphp
                            <tr
                                wire:key="email-log-student-{{ $row->user_id }}"
                                @class(['border-t border-border-soft transition-colors hover:bg-[#FAF8F9]', 'cursor-pointer' => $detailUrl])
                                @if ($detailUrl) x-data x-on:click="Livewire.navigate('{{ $detailUrl }}')" @endif
                            >
                                <td class="px-[22px] py-3.5">
                                    <div class="flex items-center gap-3">
                                        <x-avatar :user="$row->user" size="sm" />
                                        <div class="flex min-w-0 flex-col gap-0.5">
                                            <span class="font-semibold text-ink">{{ $row->user->name }}</span>
                                            <span class="text-[13px] text-subtle tabular-nums">{{ $row->user->student?->registration_no ?? $row->user->email }}</span>
                                        </div>
                                    </div>
                                </td>
                                @if ($this->isSuperAdmin)
                                    <td class="px-3 py-3.5 text-ink-soft">{{ $row->user->department?->name ?? '—' }}</td>
                                @endif
                                <td class="px-3 py-3.5 whitespace-nowrap font-medium text-ink-soft tabular-nums">{{ trans_choice(':count email|:count emails', (int) $row->total_count) }}</td>
                                <td class="px-3 py-3.5">
                                    <div class="flex flex-wrap gap-1.5">
                                        @if ($row->sent_count > 0)
                                            <flux:badge color="green" size="sm">{{ __(':count sent', ['count' => (int) $row->sent_count]) }}</flux:badge>
                                        @endif
                                        @if ($row->failed_count > 0)
                                            <flux:badge color="red" size="sm">{{ __(':count failed', ['count' => (int) $row->failed_count]) }}</flux:badge>
                                        @endif
                                        @if ($row->queued_count > 0)
                                            <flux:badge color="amber" size="sm">{{ __(':count queued', ['count' => (int) $row->queued_count]) }}</flux:badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-3 py-3.5 whitespace-nowrap text-ink-soft tabular-nums">{{ \Illuminate\Support\Carbon::parse($row->last_email_at)->format('d M Y, H:i') }}</td>
                                <td class="px-[22px] py-3.5 text-right whitespace-nowrap" x-on:click.stop>
                                    @if ($detailUrl)
                                        <flux:button :href="$detailUrl" variant="ghost" size="sm" wire:navigate>{{ __('Open') }}</flux:button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>

        <div>
            {{ $this->students->links() }}
        </div>
    @endif
</div>
