<div class="flex flex-col gap-6 py-7">
    <x-page-header :title="__('Registrar Settings')" :subtitle="__('Manage the Registrar email used when forwarding applications.')" />

    <x-panel :title="__('Forwarding')">
        <div class="flex flex-col gap-4 px-[22px] py-5">
            <flux:input type="email" wire:model="registrar_email" :label="__('Registrar email')" :description="__('HODs and Deans forward applications to this address. Leave blank to turn off forwarding to the Registrar.')" />
            <flux:input type="text" wire:model="registrar_name" :label="__('Registrar name')" :description="__('Used in the greeting (Dear …) and in the To/CC lines. If left blank, Registrar is used.')" />

            <flux:button variant="primary" class="self-end" wire:click="save">{{ __('Save') }}</flux:button>
        </div>
    </x-panel>
</div>
