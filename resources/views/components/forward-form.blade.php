{{--
    Forward an application. The Livewire component provides forward_recipients,
    forward_note and a forward() action. $options maps each target this user
    may forward to onto the reason it is unavailable right now (or null).
--}}
@props([
    'options',
])

<div class="flex flex-col gap-3 px-[22px] py-4">
    @foreach ($options as $value => $reason)
        @if ($reason)
            <p class="m-0 flex items-start gap-2 rounded-[10px] bg-[#FFF1D6] px-3 py-2.5 text-[13px] text-[#7A4A00]" data-test="forward-unavailable-{{ $value }}">
                <flux:icon icon="exclamation-triangle" variant="micro" class="mt-0.5 size-4 shrink-0" />
                {{ $reason }}
            </p>
        @endif
    @endforeach

    @if (collect($options)->filter(fn ($reason) => $reason === null)->isEmpty())
        <p class="m-0 text-sm text-subtle">{{ __('There is no one to forward this application to right now.') }}</p>
    @else
        <flux:checkbox.group wire:model="forward_recipients" :label="__('Forward to')" :description="__('Choose one or more. Everyone you choose gets the same email.')" data-test="forward-recipients">
            @foreach ($options as $value => $reason)
                @if ($reason === null && $value !== \App\Enums\ForwardTarget::Office->value)
                    <flux:checkbox :value="$value" :label="__(\App\Enums\ForwardTarget::from($value)->label())" />
                @endif
            @endforeach

            @if (($options[\App\Enums\ForwardTarget::Office->value] ?? 'unavailable') === null)
                @foreach ($this->forwardOffices as $office)
                    <p class="m-0 mt-2 text-[13px] font-semibold text-ink-soft">{{ $office->name }}</p>
                    @foreach ($office->contacts as $contact)
                        <flux:checkbox :value="'contact:'.$contact->id" :label="$contact->name.($contact->designation ? ' — '.$contact->designation : '')" />
                    @endforeach
                @endforeach
            @endif
        </flux:checkbox.group>

        <flux:error name="forward_recipients" />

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
