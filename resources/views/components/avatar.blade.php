@props([
    'user',
    'size' => 'md',
])

@php
    $sizeClasses = match ($size) {
        'sm' => 'size-8 text-xs',
        'lg' => 'size-12 text-base',
        'xl' => 'size-20 text-2xl',
        default => 'size-9 text-sm',
    };
    $url = $user->avatarUrl();
@endphp

@if ($url)
    <img
        src="{{ $url }}"
        alt="{{ $user->name }}"
        loading="lazy"
        decoding="async"
        {{ $attributes->class(['shrink-0 rounded-full object-cover', $sizeClasses]) }}
    />
@else
    <span
        role="img"
        aria-label="{{ $user->name }}"
        {{ $attributes->class(['flex shrink-0 items-center justify-center rounded-full bg-avatar font-bold text-plum-link', $sizeClasses]) }}
    ><span aria-hidden="true">{{ $user->initials() }}</span></span>
@endif
