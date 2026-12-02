<div class="flex flex-col gap-6 py-7">
    <x-page-header :title="__('Email Log')" :subtitle="__('Every email sent to students of your department, and whether it was delivered.')" />

    <section aria-label="{{ __('Email totals') }}" class="grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-3.5">
        <x-stat-tile :label="__('Total')" icon="envelope" :value="$this->counts['all']" />
        <x-stat-tile :label="__('Sent')" icon="check-circle" :value="$this->counts['sent']" />
        <x-stat-tile :label="__('Failed')" icon="exclamation-triangle" :value="$this->counts['failed']" :urgent="$this->counts['failed'] > 0" />
        <x-stat-tile :label="__('Queued')" icon="clock" :value="$this->counts['queued']" />
    </section>

    <div class="flex flex-col gap-4 rounded-[14px] border border-border bg-white px-6 py-5">
        <flux:input wire:model.live.debounce.400ms="search" :label="__('Search')" icon="magnifying-glass" :placeholder="__('Search by student name or registration number')" />

        <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('Filter by status') }}">
            @foreach ([
                '' => [__('All'), $this->counts['all']],
                'sent' => [__('Sent'), $this->counts['sent']],
                'failed' => [__('Failed'), $this->counts['failed']],
                'queued' => [__('Queued'), $this->counts['queued']],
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

    @if ($this->logs->isEmpty())
        <x-empty-state icon="envelope" :title="__('No emails found')" :description="__('Emails sent to students will appear here.')" />
    @else
        <x-panel :title="__('Emails')">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] border-collapse text-sm">
                    <thead>
                        <tr class="text-left text-xs tracking-[0.06em] text-subtle uppercase">
                            <th class="px-[22px] py-3 font-semibold">{{ __('Student') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Subject') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Status') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Sent at') }}</th>
                            <th class="px-[22px] py-3 font-semibold">{{ __('Failure reason') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->logs as $log)
                            @php
                                $applicationUrl = $log->application ? route('admin.applications.show', $log->application) : null;
                            @endphp
                            <tr
                                wire:key="email-log-{{ $log->id }}"
                                @class(['border-t border-border-soft transition-colors hover:bg-[#FAF8F9]', 'cursor-pointer' => $applicationUrl])
                                @if ($applicationUrl) x-data x-on:click="Livewire.navigate('{{ $applicationUrl }}')" @endif
                            >
                                <td class="px-[22px] py-3.5">
                                    <div class="flex items-center gap-3">
                                        <x-avatar :user="$log->user" size="sm" />
                                        <div class="flex min-w-0 flex-col gap-0.5">
                                            <span class="font-semibold text-ink">{{ $log->user->name }}</span>
                                            <span class="text-[13px] text-subtle tabular-nums">{{ $log->user->student?->registration_no ?? $log->recipient_email }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-3 py-3.5 text-ink-soft">
                                    @if ($applicationUrl)
                                        <a href="{{ $applicationUrl }}" wire:navigate class="font-medium text-plum-link no-underline hover:underline">{{ $log->subject }}</a>
                                        <span class="block text-[13px] text-subtle tabular-nums">{{ $log->application->application_no }}</span>
                                    @else
                                        {{ $log->subject }}
                                    @endif
                                </td>
                                <td class="px-3 py-3.5">
                                    <flux:badge :color="$log->status->badgeColor()" size="sm">{{ __($log->status->label()) }}</flux:badge>
                                </td>
                                <td class="px-3 py-3.5 whitespace-nowrap text-ink-soft tabular-nums">{{ $log->sent_at?->timezone(config('app.timezone'))->format('d M Y, H:i') ?? '—' }}</td>
                                <td class="px-[22px] py-3.5 text-ink-soft">{{ $log->failure_reason ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>

        <div>
            {{ $this->logs->links() }}
        </div>
    @endif
</div>
