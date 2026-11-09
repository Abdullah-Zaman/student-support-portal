<div x-on:undo-alert-resolve.window="$wire.reopen($event.detail.id)">
    @if ($this->alerts['total'] > 0)
        <x-panel :title="__('Needs attention')" data-test="needs-attention">
            <x-slot:actions>
                <span class="flex items-center gap-3">
                    <span class="text-[13px] text-subtle" data-test="needs-attention-updated">{{ __('Last updated :time', ['time' => \Carbon\CarbonImmutable::parse($this->alerts['generated_at'])->timezone(config('app.timezone'))->format('H:i')]) }}</span>
                    <a href="{{ route('super-admin.system-health') }}" wire:navigate class="text-sm font-semibold text-plum-link" data-test="needs-attention-view-all">{{ __('View all') }}</a>
                    <button type="button" wire:click="refresh" class="text-sm font-semibold text-plum-link" data-test="needs-attention-refresh">{{ __('Refresh') }}</button>
                </span>
            </x-slot:actions>

            <ul class="m-0 flex list-none flex-col p-0">
                @foreach ($this->alerts['rows'] as $alert)
                    <li wire:key="alert-{{ $alert['id'] }}" class="flex flex-wrap items-start justify-between gap-3 border-t border-border-soft px-[22px] py-3.5 first:border-t-0" data-test="alert-row">
                        <div class="flex min-w-0 flex-1 basis-72 flex-col gap-1">
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($alert['critical'])
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#FCEBEA] px-2.5 py-1 text-[13px] font-semibold whitespace-nowrap text-[#8A1C14]">
                                        <flux:icon icon="exclamation-triangle" variant="micro" class="size-3.5" />{{ __('Critical') }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#FFF1D6] px-2.5 py-1 text-[13px] font-semibold whitespace-nowrap text-[#7A4A00]">
                                        <flux:icon icon="exclamation-circle" variant="micro" class="size-3.5" />{{ __('Warning') }}
                                    </span>
                                @endif
                                <span class="text-sm font-semibold text-ink">{{ __($alert['label']) }}</span>
                            </div>
                            <p class="m-0 text-sm leading-relaxed text-ink-soft">{{ $alert['summary'] }}</p>
                            <p class="m-0 text-[13px] text-subtle">
                                {{ trans_choice('{1} Seen once|[2,*] Seen :count times', $alert['occurrences']) }}
                                &middot; {{ \Carbon\CarbonImmutable::parse($alert['last_seen'])->diffForHumans() }}
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            @if ($alert['href'])
                                <flux:button :href="$alert['href']" variant="ghost" size="sm" wire:navigate>{{ __('Open') }}</flux:button>
                            @endif
                            <flux:button variant="ghost" size="sm" wire:click="resolve('{{ $alert['id'] }}')" data-test="alert-resolve">{{ __('Mark resolved') }}</flux:button>
                        </div>
                    </li>
                @endforeach
            </ul>

            @if ($this->alerts['total'] > count($this->alerts['rows']))
                <p class="m-0 border-t border-border-soft px-[22px] py-3 text-[13px] text-subtle">{{ __('Showing the :shown most urgent of :total open alerts.', ['shown' => count($this->alerts['rows']), 'total' => $this->alerts['total']]) }}</p>
            @endif
        </x-panel>
    @endif
</div>
