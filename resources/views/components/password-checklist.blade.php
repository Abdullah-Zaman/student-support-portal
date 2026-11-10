{{--
    Live checks and strength meter for a password field. Place it inside a
    form (or any element) that has x-data="passwordGuard(...)", mark the
    password input with data-pw-password, and bind the submit button with
    x-bind:disabled="! canSubmit".
--}}
<div class="flex flex-col gap-2" data-test="password-checklist">
    <ul class="flex flex-col gap-1 text-[13px]">
        <li class="flex items-center gap-2" x-bind:class="lengthOk ? 'text-green-700' : 'text-subtle'" data-test="password-check-length">
            <span class="inline-flex size-4 items-center justify-center rounded-full border text-[10px]" x-bind:class="lengthOk ? 'border-green-700 bg-green-700 text-white' : 'border-border-soft'" aria-hidden="true" x-text="lengthOk ? '✓' : ''"></span>
            {{ __('At least 10 characters') }}
        </li>
        <li class="flex items-center gap-2" x-bind:class="identityOk ? 'text-green-700' : 'text-subtle'" data-test="password-check-identity">
            <span class="inline-flex size-4 items-center justify-center rounded-full border text-[10px]" x-bind:class="identityOk ? 'border-green-700 bg-green-700 text-white' : 'border-border-soft'" aria-hidden="true" x-text="identityOk ? '✓' : ''"></span>
            {{ __("Doesn't contain your name or email") }}
        </li>
    </ul>

    <div x-show="hasPassword" x-cloak class="flex items-center gap-2" data-test="password-strength">
        <div class="flex flex-1 gap-1" aria-hidden="true">
            @foreach ([1, 2, 3] as $bar)
                <span class="h-1.5 flex-1 rounded-full bg-[#EFEAED]" x-bind:class="strengthBars >= {{ $bar }} ? strengthColor : ''"></span>
            @endforeach
        </div>
        <span class="text-[13px] font-semibold text-ink-soft" x-text="strengthLabel"></span>
    </div>

    <p class="text-[13px] text-subtle">{{ __("We'll also check this password hasn't appeared in a known data leak.") }}</p>
</div>
