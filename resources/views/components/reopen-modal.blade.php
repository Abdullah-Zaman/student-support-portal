@props([
    'max',
])

<flux:modal.trigger name="confirm-reopen">
    <flux:button variant="primary" class="w-full">{{ __('Reopen application') }}</flux:button>
</flux:modal.trigger>

<flux:modal name="confirm-reopen" class="md:w-96">
    <div class="space-y-5">
        <div>
            <flux:heading size="lg">{{ __('Reopen this application?') }}</flux:heading>
            <flux:subheading>{{ __('The application returns to Under Review and the student will be notified.') }}</flux:subheading>
        </div>

        <flux:textarea
            wire:model="reopen_reason"
            :label="__('Reason for reopening (optional)')"
            :description="__('Visible only to staff. Never shown to the student.')"
            rows="3"
            maxlength="500"
        />

        <flux:textarea
            wire:model="reopen_message"
            :label="__('Message to the student (optional)')"
            rows="3"
            maxlength="{{ $max }}"
        />

        <div class="flex gap-2">
            <flux:spacer />

            <flux:modal.close>
                <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>

            <flux:button variant="primary" wire:click="reopen">{{ __('Reopen') }}</flux:button>
        </div>
    </div>
</flux:modal>
