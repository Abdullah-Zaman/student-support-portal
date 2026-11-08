@props([
    'announcement',
])

<article {{ $attributes->class(['flex flex-col gap-1.5 rounded-[10px] border border-amber-300 bg-amber-50 px-3 py-2.5']) }}>
    <span class="text-[13px] font-semibold tabular-nums text-amber-800">{{ $announcement->eventTimeLabel() }}</span>
    <h3 class="m-0 text-sm leading-snug font-bold text-ink">{{ $announcement->title }}</h3>
    <flux:badge color="amber" size="sm" icon="calendar-days" class="self-start">{{ __('Event') }}</flux:badge>
    <p class="m-0 flex items-start gap-1.5 text-[13px] text-ink-soft">
        <flux:icon icon="map-pin" variant="micro" class="mt-0.5 size-3.5 text-subtle" />
        <span class="sr-only">{{ __('Venue') }}</span>
        {{ $announcement->event_venue }}
    </p>
</article>
