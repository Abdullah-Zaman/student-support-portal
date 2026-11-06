@props([
    'url' => null,
    'initials' => '?',
    'name' => '',
])

@if ($url)
    <img
        src="{{ $url }}"
        alt="{{ $name }}"
        loading="lazy"
        decoding="async"
        referrerpolicy="no-referrer"
        {{ $attributes->class(['size-10 shrink-0 rounded-full object-cover']) }}
    />
@else
    <span
        role="img"
        aria-label="{{ $name }}"
        {{ $attributes->class(['flex size-10 shrink-0 items-center justify-center rounded-full bg-avatar text-sm font-bold text-plum-link']) }}
    ><span aria-hidden="true">{{ $initials }}</span></span>
@endif
