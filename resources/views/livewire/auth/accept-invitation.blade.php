<x-layouts::auth :title="__('Set your password')">
    <div class="flex flex-col gap-4">
        @if ($valid)
            <x-auth-header :title="__('Set your password')" :description="__('Choose a password for your account. You will be signed in right after.')" />

            <form method="POST" action="{{ route('staff-invitation.store', $token) }}" class="flex flex-col gap-4" x-data="passwordGuard({ name: @js($staffName), email: @js($staffEmail) })" x-on:input="read()" x-on:change="read()">
                @csrf

                <flux:input
                    name="password"
                    data-pw-password
                    :label="__('New password')"
                    type="password"
                    required
                    autocomplete="new-password"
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

                <x-password-checklist />

                <flux:button type="submit" variant="primary" class="w-full" :loading="false" x-bind:disabled="! canSubmit">{{ __('Set password and sign in') }}</flux:button>
            </form>
        @else
            <x-auth-header :title="__('Invitation link not valid')" :description="__('This link has expired, was already used, or was replaced by a newer one. Ask the Super Admin to send a new invitation.')" />

            <flux:button :href="route('login')" variant="primary" class="w-full">{{ __('Go to sign in') }}</flux:button>
        @endif
    </div>
</x-layouts::auth>
