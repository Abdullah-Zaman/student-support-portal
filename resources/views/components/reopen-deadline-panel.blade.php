@props([
    'application',
    'canExtend' => false,
])

@php
    $deadline = $application->studentReopenDeadline();
@endphp

@if ($deadline)
    <x-panel :title="__('Student reopen')">
        <div class="flex flex-col gap-3 px-[22px] py-4" data-test="reopen-deadline">
            <p class="m-0 text-sm text-ink-soft">
                {{ $deadline->isPast()
                    ? __('The student could reopen this until :date.', ['date' => $deadline->format('j M Y')])
                    : __('The student can reopen this until :date.', ['date' => $deadline->format('j M Y')]) }}
            </p>

            @if ($canExtend)
                <flux:modal.trigger name="confirm-extend-reopen">
                    <flux:button class="w-full">{{ __('Extend deadline') }}</flux:button>
                </flux:modal.trigger>

                <flux:modal name="confirm-extend-reopen" class="md:w-96">
                    <div class="space-y-5">
                        <div>
                            <flux:heading size="lg">{{ __('Extend the reopen deadline?') }}</flux:heading>
                            <flux:subheading>{{ __('The student will be able to reopen this application until the date you choose.') }}</flux:subheading>
                        </div>

                        <flux:input type="date" wire:model="reopen_until_input" :label="__('New deadline')" :min="$deadline->copy()->addDay()->format('Y-m-d')" />

                        <div class="flex gap-2">
                            <flux:spacer />

                            <flux:modal.close>
                                <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                            </flux:modal.close>

                            <flux:button variant="primary" wire:click="extendReopenDeadline">{{ __('Extend') }}</flux:button>
                        </div>
                    </div>
                </flux:modal>
            @endif
        </div>
    </x-panel>
@endif
