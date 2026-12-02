@props([
    'tiles' => [],
    'support' => null,
    'subtitle' => null,
])

@php
    $user = auth()->user();

    if ($subtitle === null) {
        $roleLabel = __($user->staffRole()?->fullLabel() ?? 'Admin Officer');
        $scope = $user->hasRole(\App\Enums\RoleName::Dean->value) ? $user->faculty?->name : $user->department?->name;
        $subtitle = $roleLabel.($scope ? ' · '.$scope : '');
    }
@endphp

<section aria-label="{{ __('Overview') }}" {{ $attributes->class(['rounded-[20px] bg-[#744F6A] px-5 py-6 text-white sm:px-9 sm:py-8']) }} data-test="dashboard-banner">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <x-avatar :user="$user" class="!size-[60px] !text-xl" />
            <div class="flex min-w-0 flex-col gap-1">
                <p class="m-0 text-sm text-[#EADCF0]">{{ now()->format('l, j F Y') }}</p>
                <h1 class="m-0 text-2xl leading-tight font-bold text-white sm:text-[30px]">{{ \App\Support\Greeting::forUser($user) }}</h1>
                <p class="m-0 text-sm text-[#EADCF0]">{{ $subtitle }}</p>
            </div>
        </div>

        @isset($actions)
            <div class="flex items-center gap-3">{{ $actions }}</div>
        @endisset
    </div>

    @if ($support)
        <p class="m-0 mt-4 text-sm text-white">{{ $support }}</p>
    @endif

    <div class="mt-6 grid grid-cols-2 gap-3.5 sm:grid-cols-[repeat(auto-fit,minmax(180px,1fr))]">
        @foreach ($tiles as $tile)
            @php
                $main = $tile['main'] ?? false;
                $tileClasses = \Illuminate\Support\Arr::toCssClasses([
                    'flex flex-col gap-1.5 rounded-[14px] p-4 no-underline',
                    'transition hover:opacity-90' => isset($tile['href']),
                    'bg-white text-[#4A2C42]' => $main,
                    'bg-white/[.14] text-white' => ! $main,
                ]);
            @endphp
            @if (isset($tile['href']))
                <a href="{{ $tile['href'] }}" wire:navigate class="{{ $tileClasses }}">
                    <span @class(['text-[32px] leading-none font-bold tabular-nums', 'text-[#9F1239]' => $main])>{{ $tile['value'] }}</span>
                    <span class="text-sm font-medium">{{ $tile['label'] }}</span>
                </a>
            @else
                <div class="{{ $tileClasses }}">
                    <span @class(['text-[32px] leading-none font-bold tabular-nums', 'text-[#9F1239]' => $main])>{{ $tile['value'] }}</span>
                    <span class="text-sm font-medium">{{ $tile['label'] }}</span>
                </div>
            @endif
        @endforeach
    </div>
</section>
