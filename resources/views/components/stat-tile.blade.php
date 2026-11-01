@props([
    'label',
    'value',
    'note' => null,
    'urgent' => false,
    'href' => null,
    'icon' => 'chart-bar',
])

@php
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }}
    @if ($href) href="{{ $href }}" @endif
    {{ $attributes->class([
        'flex flex-col gap-3 rounded-[14px] p-6 no-underline shadow-card',
        'border border-border bg-[#F3E8FF]' => ! $urgent,
        'border border-[#F3C4C0] bg-[#FCEBEA]' => $urgent,
        'transition hover:shadow-md' => $href,
    ]) }}
>
    <span class="flex size-10 items-center justify-center rounded-[10px] bg-white {{ $urgent ? 'text-[#8A1C14]' : 'text-plum-link' }}">
        <flux:icon :icon="$icon" variant="outline" class="size-5" />
    </span>

    <span class="text-[32px] leading-none font-bold tracking-tight tabular-nums {{ $urgent ? 'text-[#8A1C14]' : 'text-ink' }}">{{ $value }}</span>
    <span class="text-sm font-medium {{ $urgent ? 'text-[#8A1C14]' : 'text-ink-soft' }}">{{ $label }}</span>

    @if ($note)
        <span class="-mt-1.5 text-[13px] {{ $urgent ? 'text-[#8A1C14]' : 'text-muted' }}">{{ $note }}</span>
    @endif
</{{ $tag }}>
