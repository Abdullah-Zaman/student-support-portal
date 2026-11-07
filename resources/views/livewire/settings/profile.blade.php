<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-settings.layout :heading="__('Profile')" :subheading="__('Update your name and email address')">
        <div class="mt-6">
            <livewire:settings.profile-photo />
        </div>

        <flux:separator class="mt-6" />

        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            @if (auth()->user()->staffRole())
                <flux:input wire:model="greet_as" :label="__('Greet me as')" type="text" maxlength="40" :placeholder="__('e.g. Dr. Aqeel')" :description="__('Optional. Used in your dashboard greeting.')" />
            @endif

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                    </div>
                @endif
            </div>

            @if (auth()->user()->staffRole())
                <flux:textarea wire:model="email_signature" :label="__('Email signature')" rows="4" maxlength="500" :description="__('Added to the end of the correspondence emails you send. Name, designation, department and university by default.')" />
            @endif

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>

        @can('manage-gmail')
            <flux:separator class="my-6" />

            <livewire:settings.connected-gmail />
        @endcan
    </x-settings.layout>
</section>
