@props([
    'icon' => 'inbox',
    'title',
    'description' => null,
])

<div {{ $attributes->class(['flex flex-col items-center justify-center gap-3 rounded-[14px] border border-dashed border-border-input bg-white px-6 py-12 shadow-card text-center']) }}>
    <span class="flex size-14 items-center justify-center rounded-full bg-[#F3E8FF] text-plum-link">
        <flux:icon :icon="$icon" class="size-7" />
    </span>

    <flux:heading size="lg">{{ $title }}</flux:heading>

    @if ($description)
        <flux:subheading>{{ $description }}</flux:subheading>
    @endif

    @isset($action)
        <div class="mt-2">
            {{ $action }}
        </div>
    @endisset
</div>
