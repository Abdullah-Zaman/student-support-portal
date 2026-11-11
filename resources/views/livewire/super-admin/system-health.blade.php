<div class="flex flex-col gap-6 py-7" x-on:undo-alert-resolve.window="$wire.reopen($event.detail.id)">
    <x-page-header :title="__('System health')" :subtitle="__('Everything the monitoring has raised. Open alerts clear themselves when the problem goes away.')" />

    <div class="flex flex-wrap gap-2" role="tablist" aria-label="{{ __('Alert status') }}">
        <button type="button" role="tab" aria-selected="{{ $tab !== 'resolved' ? 'true' : 'false' }}" wire:click="$set('tab', 'open')" data-test="health-tab-open"
            class="min-h-9 cursor-pointer rounded-full border px-3.5 py-1.5 text-[13px] font-semibold {{ $tab !== 'resolved' ? 'border-plum bg-plum text-white' : 'border-border-input bg-white text-ink-soft' }}">{{ __('Open') }} ({{ $this->openCount }})</button>
        <button type="button" role="tab" aria-selected="{{ $tab === 'resolved' ? 'true' : 'false' }}" wire:click="$set('tab', 'resolved')" data-test="health-tab-resolved"
            class="min-h-9 cursor-pointer rounded-full border px-3.5 py-1.5 text-[13px] font-semibold {{ $tab === 'resolved' ? 'border-plum bg-plum text-white' : 'border-border-input bg-white text-ink-soft' }}">{{ __('Resolved') }} ({{ $this->resolvedCount }})</button>
    </div>

    <div class="flex flex-wrap items-end gap-3">
        <div class="flex min-w-0 flex-1 basis-40 flex-col gap-1">
            <flux:select wire:model.live="severity" :label="__('Severity')">
                <flux:select.option value="">{{ __('All severities') }}</flux:select.option>
                @foreach (\App\Enums\AlertSeverity::cases() as $option)
                    <flux:select.option :value="$option->value">{{ __($option->label()) }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="flex min-w-0 flex-1 basis-40 flex-col gap-1">
            <flux:select wire:model.live="group" :label="__('Type')">
                <flux:select.option value="">{{ __('All types') }}</flux:select.option>
                @foreach (\App\Livewire\SuperAdmin\SystemHealth::GROUPS as $value => $label)
                    <flux:select.option :value="$value">{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        @if ($severity !== '' || $group !== '')
            <flux:button variant="ghost" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
        @endif
    </div>

    @if ($this->alerts->isEmpty())
        <x-empty-state icon="shield-check" :title="$tab === 'resolved' ? __('No resolved alerts') : __('No open alerts')" :description="__('Nothing matches right now.')" />
    @else
        <x-panel :title="$tab === 'resolved' ? __('Resolved alerts') : __('Open alerts')">
            <ul class="m-0 flex list-none flex-col p-0">
                @foreach ($this->alerts as $alert)
                    <li wire:key="health-{{ $alert->id }}" class="flex flex-wrap items-start justify-between gap-3 border-t border-border-soft px-[22px] py-3.5 first:border-t-0" data-test="health-row">
                        <div class="flex min-w-0 flex-1 basis-72 flex-col gap-1">
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($alert->isCritical())
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#FCEBEA] px-2.5 py-1 text-[13px] font-semibold whitespace-nowrap text-[#8A1C14]"><flux:icon icon="exclamation-triangle" variant="micro" class="size-3.5" />{{ __('Critical') }}</span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#FFF1D6] px-2.5 py-1 text-[13px] font-semibold whitespace-nowrap text-[#7A4A00]"><flux:icon icon="exclamation-circle" variant="micro" class="size-3.5" />{{ __('Warning') }}</span>
                                @endif
                                @if ($alert->isReopened())
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#B42318] px-2.5 py-1 text-[13px] font-semibold whitespace-nowrap text-white" data-test="health-reopened"><flux:icon icon="arrow-path" variant="micro" class="size-3.5" />{{ __('Reopened') }}</span>
                                @endif
                                <span class="text-sm font-semibold text-ink">{{ __($alert->type->label()) }}</span>
                            </div>
                            <p class="m-0 text-sm leading-relaxed text-ink-soft">{{ $alert->summary }}</p>
                            <p class="m-0 text-[13px] text-subtle">
                                {{ __('First seen :time', ['time' => $alert->first_seen_at->timezone(config('app.timezone'))->format('j M Y, g:i A')]) }}
                                &middot; {{ __('Last seen :time', ['time' => $alert->last_seen_at->timezone(config('app.timezone'))->format('j M Y, g:i A')]) }}
                                &middot; {{ trans_choice('{1} Seen once|[2,*] Seen :count times', $alert->occurrences) }}
                                @if ($alert->resolved_at)
                                    &middot; {{ __('Resolved :time', ['time' => $alert->resolved_at->timezone(config('app.timezone'))->format('j M Y, g:i A')]) }}
                                    &middot; <span data-test="health-resolution">
                                        @if ($alert->resolution === 'manual')
                                            {{ $alert->resolver ? __('Resolved manually by :name', ['name' => $alert->resolver->name]) : __('Resolved manually') }}
                                        @elseif ($alert->resolution === 'quiet')
                                            {{ __('Resolved automatically, not seen for :hours hours', ['hours' => config('monitoring.retention.event_quiet_hours')]) }}
                                        @else
                                            {{ __('Resolved automatically') }}
                                        @endif
                                    </span>
                                @endif
                                @if ($alert->reopened_count > 0)
                                    &middot; <span data-test="health-reopen-count">{{ trans_choice('{1} Reopened once|[2,*] Reopened :count times', $alert->reopened_count) }}</span>
                                @endif
                            </p>
                        </div>
                        @unless ($alert->resolved_at)
                            <flux:button variant="ghost" size="sm" wire:click="resolve('{{ $alert->ulid }}')" data-test="health-resolve">{{ __('Mark resolved') }}</flux:button>
                        @endunless
                    </li>
                @endforeach
            </ul>
        </x-panel>

        {{ $this->alerts->links() }}
    @endif
</div>
