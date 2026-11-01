@props([
    'padding' => true,
])

<div {{ $attributes->class(['rounded-[14px] border border-border bg-white shadow-card', 'p-6' => $padding]) }}>
    {{ $slot }}
</div>
