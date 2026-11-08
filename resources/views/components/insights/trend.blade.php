@props([
    'weeks',
])

@php
    $max = max(1, collect($weeks)->max('count') ?? 0);
    $count = count($weeks);
    $slot = 600 / max(1, $count);
    $barWidth = $slot * 0.62;
    $chartHeight = 130;
    $summary = collect($weeks)->map(fn ($week) => $week['label'].': '.$week['count'])->implode(', ');
@endphp

<div {{ $attributes->class(['px-6 py-5']) }}>
    <svg viewBox="0 0 600 175" class="h-auto w-full" role="img" aria-label="{{ __('Applications submitted per week') }}. {{ $summary }}">
        <line x1="0" y1="{{ $chartHeight + 10 }}" x2="600" y2="{{ $chartHeight + 10 }}" stroke="#E7E2E5" stroke-width="1" />

        @foreach ($weeks as $index => $week)
            @php
                $height = $week['count'] > 0 ? max(3, $week['count'] / $max * $chartHeight) : 0;
                $x = $index * $slot + ($slot - $barWidth) / 2;
                $y = $chartHeight + 10 - $height;
            @endphp
            <rect x="{{ round($x, 1) }}" y="{{ round($y, 1) }}" width="{{ round($barWidth, 1) }}" height="{{ round($height, 1) }}" rx="3" fill="{{ $week['current'] ? '#875A7B' : '#DCC8D6' }}">
                <title>{{ __('Week of :week', ['week' => $week['label']]) }}: {{ $week['count'] }}</title>
            </rect>
            @if ($week['current'])
                <text x="{{ round($x + $barWidth / 2, 1) }}" y="{{ round(max(12, $y - 6), 1) }}" text-anchor="middle" font-size="13" font-weight="700" fill="#4A2C42">{{ $week['count'] }}</text>
            @endif
            @if ($index % 2 === 0 || $week['current'])
                <text x="{{ round($x + $barWidth / 2, 1) }}" y="{{ $chartHeight + 30 }}" text-anchor="middle" font-size="11" fill="#6B626B">{{ $week['label'] }}</text>
            @endif
        @endforeach
    </svg>
</div>
