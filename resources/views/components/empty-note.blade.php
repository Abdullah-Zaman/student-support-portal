@props([
    'icon' => 'inbox',
])

<div {{ $attributes->class(['flex flex-col items-center gap-2.5 px-6 py-8 text-center text-sm text-muted']) }}>
    <span class="flex size-10 items-center justify-center rounded-full bg-[#F3E8FF] text-plum-link">
        <flux:icon :icon="$icon" variant="outline" class="size-5" />
    </span>
    <span>{{ $slot }}</span>
</div>
