<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Security settings') }}</flux:heading>

    <x-settings.layout
        :heading="auth()->user()->has_password ? __('Update password') : __('Set a password')"
        :subheading="auth()->user()->has_password ? __('Ensure your account is using a long, random password to stay secure') : __('You signed up with Google. Set a password if you also want to log in with your email and password.')"
    >
        <form method="POST" wire:submit="updatePassword" class="mt-6 space-y-6">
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
                :label="__('New password')"
                type="password"
                required
                autocomplete="new-password"
                :description="__('At least 10 characters. Common or breached passwords are not accepted.')"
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

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit" data-test="update-password-button">{{ __('Save') }}</flux:button>
            </div>
        </form>


    </x-settings.layout>

</section>
