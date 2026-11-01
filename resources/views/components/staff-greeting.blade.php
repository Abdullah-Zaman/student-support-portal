@props([
    'support' => null,
])

<div {{ $attributes->class(['flex flex-col gap-1']) }}>
    <p class="m-0 text-[17px] font-semibold text-ink">{{ \App\Support\Greeting::forUser(auth()->user()) }}</p>

    @if ($support)
        <p class="m-0 text-sm text-muted">{{ $support }}</p>
    @endif
</div>
