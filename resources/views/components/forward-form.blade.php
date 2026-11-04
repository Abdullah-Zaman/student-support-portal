{{--
    Forward an application. The Livewire component provides forward_recipients,
    forward_note and a forward() action. $options maps each target this user
    may forward to onto the reason it is unavailable right now (or null).
    The picker below is Alpine state entangled with forward_recipients; the
    server still validates and authorizes every recipient.
--}}
@props([
    'options',
])

@php
    $officeTarget = \App\Enums\ForwardTarget::Office->value;
    $offices = $this->forwardOffices;
@endphp

<div class="flex flex-col gap-3 px-[22px] py-4">
    @foreach ($options as $value => $reason)
        @if ($reason && ! ($value === $officeTarget && $offices->isNotEmpty()))
            <p class="m-0 flex items-start gap-2 rounded-[10px] bg-[#FFF1D6] px-3 py-2.5 text-[13px] text-[#7A4A00]" data-test="forward-unavailable-{{ $value }}">
                <flux:icon icon="exclamation-triangle" variant="micro" class="mt-0.5 size-4 shrink-0" />
                {{ $reason }}
            </p>
        @endif
    @endforeach

    @if (collect($options)->filter(fn ($reason) => $reason === null)->isEmpty())
        <p class="m-0 text-sm text-subtle">{{ __('There is no one to forward this application to right now.') }}</p>
    @else
        <x-recipient-picker
            model="forward_recipients"
            other-model="forward_cc"
            :label="__('To')"
            :hint="__('Choose one or more. Everyone you choose gets the same email.')"
            :options="$options"
            :offices="$offices"
        />

        <flux:error name="forward_recipients" />

        <details class="group flex flex-col gap-3" data-test="forward-cc-section" @if (count($this->forward_cc) > 0) open @endif>
            <summary class="flex min-h-11 cursor-pointer items-center gap-2 text-sm font-semibold text-plum-dark">
                <flux:icon icon="user-plus" variant="micro" class="size-4" />
                {{ __('Add CC') }}
            </summary>
            <div class="mt-3">
                <x-recipient-picker
                    model="forward_cc"
                    other-model="forward_recipients"
                    :label="__('CC')"
                    :hint="__('They get a copy of the same email and can read this message.')"
                    :options="$options"
                    :offices="$offices"
                    prefix="cc"
                />
            </div>
        </details>
        <flux:error name="forward_cc" />

        <flux:textarea wire:model="forward_note" :label="__('Note')" rows="3" maxlength="1000" :placeholder="__('Why you are forwarding it and what you need.')" />

        <x-confirm-modal
            name="confirm-forward"
            :heading="__('Forward this application?')"
            :text="__('The student will only see where it was forwarded, never your note.')"
            :confirmLabel="__('Forward')"
            variant="primary"
            confirmAction="forward"
        >
            <x-slot:trigger>
                <flux:button variant="primary" icon="arrow-uturn-right" class="w-full" wire:loading.attr="disabled" wire:target="forward">{{ __('Forward') }}</flux:button>
            </x-slot:trigger>
        </x-confirm-modal>
    @endif
</div>
