<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Security settings') }}</flux:heading>

    <x-settings.layout
        :heading="auth()->user()->has_password ? __('Update password') : __('Set a password')"
        :subheading="auth()->user()->has_password ? __('Ensure your account is using a long, random password to stay secure') : __('You signed up with Google. Set a password if you also want to log in with your email and password.')"
    >
        <form method="POST" wire:submit="updatePassword" class="mt-6 space-y-6" x-data="passwordGuard({ name: @js(auth()->user()->name), email: @js(auth()->user()->email) })" x-on:input="read()" x-on:change="read()">
            @if (auth()->user()->has_password)
                <flux:input
                    wire:model="current_password"
                    :label="__('Current password')"
                    type="password"
                    required
                    autocomplete="current-password"
                    viewable
                />
            @endif
            <flux:input
                wire:model="password"
                data-pw-password
                :label="__('New password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />
            <flux:input
                wire:model="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <x-password-checklist />

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit" :loading="false" x-bind:disabled="! canSubmit" data-test="update-password-button">
                    <flux:icon icon="loading" class="size-4" wire:loading wire:target="updatePassword" />
                    {{ __('Save') }}
                </flux:button>
            </div>
        </form>


    </x-settings.layout>

</section>
