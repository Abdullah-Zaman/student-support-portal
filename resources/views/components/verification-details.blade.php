@props([
    'student',
    'verification' => null,
])

{{-- What the student entered next to what was read from the card. --}}
<dl class="m-0 grid grid-cols-1 gap-x-8 gap-y-3 text-sm sm:grid-cols-2">
    <div class="flex flex-col gap-0.5">
        <dt class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Name in account') }}</dt>
        <dd class="m-0 font-semibold text-ink">{{ $student->user->name }}</dd>
    </div>
    <div class="flex flex-col gap-0.5">
        <dt class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Name read from card') }}</dt>
        <dd class="m-0 font-semibold text-ink">
            {{ $verification?->extracted_name ?? '—' }}
            @if ($verification?->name_matched !== null)
                <flux:badge :color="$verification->name_matched ? 'green' : 'red'" size="sm" :icon="$verification->name_matched ? 'check' : 'x-mark'">{{ $verification->name_matched ? __('Matches') : __('Does not match') }}</flux:badge>
            @endif
        </dd>
    </div>
    <div class="flex flex-col gap-0.5">
        <dt class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Registration no. in account') }}</dt>
        <dd class="m-0 font-semibold text-ink tabular-nums">{{ $student->registration_no }}</dd>
    </div>
    <div class="flex flex-col gap-0.5">
        <dt class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Registration no. read from card') }}</dt>
        <dd class="m-0 font-semibold text-ink tabular-nums">
            {{ $verification?->extracted_registration_no ?? '—' }}
            @if ($verification?->roll_matched !== null)
                <flux:badge :color="$verification->roll_matched ? 'green' : 'red'" size="sm" :icon="$verification->roll_matched ? 'check' : 'x-mark'">{{ $verification->roll_matched ? __('Matches') : __('Does not match') }}</flux:badge>
            @endif
        </dd>
    </div>
</dl>
