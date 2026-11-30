<x-layouts::auth :title="__('Reset password')">
    <div class="flex flex-col gap-4">
        <x-auth-header :title="__('Reset your password')" :description="__('Choose a new password for your account below.')" />

        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-4" x-data="passwordGuard()" x-on:input="read()" x-on:change="read()">
            @csrf
            <input type="hidden" name="token" value="{{ request()->route('token') }}">

            <flux:input
                name="email"
                data-pw-email
                value="{{ request('email') }}"
                :label="__('University email')"
                type="email"
                required
                autocomplete="email"
                placeholder="name@superior.edu.pk"
            />

            <flux:input
                name="password"
                data-pw-password
                :label="__('New password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('New password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <flux:input
                name="password_confirmation"
                :label="__('Confirm new password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm new password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <x-password-checklist />

            <flux:button type="submit" variant="primary" class="w-full" :loading="false" x-bind:disabled="! canSubmit" data-test="reset-password-button">
                {{ __('Reset password') }}
            </flux:button>
        </form>
    </div>
</x-layouts::auth>
