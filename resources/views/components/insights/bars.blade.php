@props([
    'rows',
    'bar' => 'bg-plum',
    'empty' => null,
])

@php
    $max = max(1, collect($rows)->max('count') ?? 0);
@endphp

<div {{ $attributes->class(['flex flex-col gap-3 px-6 py-5']) }}>
    @forelse ($rows as $row)
        <div class="grid grid-cols-[minmax(0,9rem)_1fr_auto] items-center gap-3 sm:grid-cols-[minmax(0,12rem)_1fr_auto]">
            <span class="truncate text-sm text-ink-soft" title="{{ __($row['label']) }}">{{ __($row['label']) }}</span>
            <span class="h-2.5 overflow-hidden rounded-full bg-[#F3EFF2]">
                <span class="block h-full rounded-full {{ $row['bar'] ?? $bar }}" style="width: {{ $row['count'] > 0 ? max(2, round($row['count'] / $max * 100)) : 0 }}%"></span>
            </span>
            <span class="min-w-8 text-end text-sm font-semibold text-ink tabular-nums">{{ number_format($row['count']) }}</span>
        </div>
    @empty
        <p class="m-0 text-sm text-muted">{{ $empty ?? __('No applications in this period.') }}</p>
    @endforelse
</div>
