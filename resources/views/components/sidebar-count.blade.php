@props(['count' => 0])

@if ((int) $count > 0)
    <span {{ $attributes->class('ms-auto inline-flex min-h-[22px] min-w-[22px] shrink-0 items-center justify-center rounded-full bg-white px-1.5 text-xs font-bold leading-none text-[#4A2C42] tabular-nums') }} data-sidebar-count>{{ (int) $count > 99 ? '99+' : (int) $count }}</span>
@endif
