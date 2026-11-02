<div class="flex flex-col gap-4">
    <x-auth-header
        :title="__('Create an account')"
        :description="$this->programs->isEmpty()
            ? __('Registration is not open for any program right now.')
            : __('Only students of :programs with a university email can register.', ['programs' => $this->programs->pluck('code')->join(', ', ' and ')])"
    />

    @if ($viaGoogle)
        <div class="flex items-start justify-between gap-3 rounded-lg border border-border-soft bg-[#FAF8F9] px-3 py-2.5 text-sm text-ink-soft" data-test="google-registration-notice">
            <span>{{ __('Your email is confirmed by Google. Fill in the rest to finish.') }}</span>
            <button type="button" wire:click="cancelGoogle" class="min-h-11 shrink-0 text-[13px] font-semibold text-plum-dark">{{ __('Use another way') }}</button>
        </div>
    @elseif (filled(config('services.google.client_id')))
        <x-google-sign-in-button :href="route('google.student')" :label="__('Register with Google')" test="google-register-button" />

        <div class="flex items-center gap-3 text-[13px] text-placeholder">
            <span class="h-px flex-1 bg-border-soft"></span>
            {{ __('or fill in your details') }}
            <span class="h-px flex-1 bg-border-soft"></span>
        </div>
    @endif

    <form wire:submit="register" class="flex flex-col gap-3.5">
        <!-- Name -->
        <x-validated-field>
            <flux:input
                wire:model.live="name"
                wire:blur="blurred('name')"
                :label="__('Full name')"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Full name')"
            />
        </x-validated-field>

        <!-- Program -->
        <x-validated-field>
            <flux:select wire:model.live="program" wire:blur="blurred('program')" :label="__('Program')" :placeholder="__('Select your program')" required>
                @foreach ($this->programs as $programOption)
                    <flux:select.option :value="$programOption->code" wire:key="program-{{ $programOption->id }}">{{ $programOption->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </x-validated-field>

        <!-- Registration No. -->
        @php
            $registrationNoExample = $this->registrationNoExample;
        @endphp
        <x-validated-field>
            <div class="flex flex-col gap-1">
                <flux:input
                    wire:model.live="registration_no"
                    wire:blur="blurred('registration_no')"
                    :label="__('Registration no.')"
                    type="text"
                    required
                    autocomplete="off"
                    :placeholder="$registrationNoExample"
                />
                <span class="text-xs text-subtle">{{ __('Format: :example', ['example' => $registrationNoExample]) }}</span>
            </div>
        </x-validated-field>

        <!-- Email Address -->
        <x-validated-field>
            <flux:input
                wire:model.live="email"
                wire:blur="blurred('email')"
                :label="__('University email')"
                type="email"
                required
                :readonly="$viaGoogle"
                autocomplete="email"
                placeholder="name@superior.edu.pk"
            />
        </x-validated-field>

        <!-- Current Semester (not for passed-out students) -->
        @unless ($this->isAlumniFormat)
            <x-validated-field>
                <flux:select wire:model.live="current_semester" wire:blur="blurred('current_semester')" :label="__('Current semester')" :placeholder="__('Select semester')" required>
                    @foreach (range(1, 8) as $semester)
                        <flux:select.option :value="(string) $semester">{{ $semester }}</flux:select.option>
                    @endforeach
                </flux:select>
            </x-validated-field>
        @endunless

        <div class="grid gap-3.5 sm:grid-cols-2">
        <!-- Password -->
        <x-validated-field>
            <flux:input
                wire:model.live="password"
                wire:blur="blurred('password')"
                :label="$viaGoogle ? __('Password (optional)') : __('Password')"
                type="password"
                :required="! $viaGoogle"
                autocomplete="new-password"
                :placeholder="__('Password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />
        </x-validated-field>

        <!-- Confirm Password -->
        <x-validated-field>
            <flux:input
                wire:model.live="password_confirmation"
                wire:blur="blurred('password_confirmation')"
                :label="__('Confirm password')"
                type="password"
                :required="! $viaGoogle"
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />
        </x-validated-field>
        </div>

        <div class="flex items-center justify-end">
            <flux:button type="submit" variant="primary" class="w-full" data-test="register-user-button">
                {{ __('Create account') }}
            </flux:button>
        </div>
    </form>

    <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-muted">
        <span>{{ __('Already have an account?') }}</span>
        <flux:link :href="route('login')" wire:navigate>{{ __('Log in') }}</flux:link>
    </div>
</div>
