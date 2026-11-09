<x-layouts::auth :title="__('Set your password')">
    <div class="flex flex-col gap-4">
        @if ($valid)
            <x-auth-header :title="__('Set your password')" :description="__('Choose a password for your account. You will be signed in right after.')" />

            <form method="POST" action="{{ route('staff-invitation.store', $token) }}" class="flex flex-col gap-4">
                @csrf

                <flux:input
                    name="password"
                    :label="__('New password')"
                    type="password"
                    required
                    autocomplete="new-password"
                    :description="__('At least 10 characters. Common or breached passwords are not accepted.')"
                    passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                    viewable
                />

                <flux:input
                    name="password_confirmation"
                    :label="__('Confirm new password')"
                    type="password"
                    required
                    autocomplete="new-password"
                    passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                    viewable
                />

                <flux:button type="submit" variant="primary" class="w-full">{{ __('Set password and sign in') }}</flux:button>
            </form>
        @else
            <x-auth-header :title="__('Invitation link not valid')" :description="__('This link has expired, was already used, or was replaced by a newer one. Ask the Super Admin to send a new invitation.')" />

            <flux:button :href="route('login')" variant="primary" class="w-full">{{ __('Go to sign in') }}</flux:button>
        @endif
    </div>
</x-layouts::auth>
