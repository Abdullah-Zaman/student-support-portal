@props([
    'href',
    'label',
])

<div {{ $attributes->class(['-mb-2']) }}>
    <a href="{{ $href }}" wire:navigate data-back-link class="inline-flex min-h-8 items-center gap-1 text-sm font-semibold text-plum-link no-underline hover:underline" data-test="back-link">
        <flux:icon icon="arrow-left" variant="micro" class="size-4" />
        {{ __('Back to :page', ['page' => $label]) }}
    </a>
</div>
