{{-- One line, so Markdown leaves the HTML block alone. Inline styles because the badge colours must survive every mail client. --}}
@props(['name', 'number', 'label', 'tone' => 'gray'])
@php
    [$background, $color] = match ($tone) {
        'amber' => ['#FEF3C7', '#92400E'],
        'blue' => ['#DBEAFE', '#1E40AF'],
        'green' => ['#DCFCE7', '#166534'],
        'red' => ['#FEE2E2', '#991B1B'],
        'purple' => ['#EDE9FE', '#5B21B6'],
        default => ['#F3F4F6', '#374151'],
    };
@endphp
<p class="status-line">{{ $name }}, your application <strong>{{ $number }}</strong> has been updated to: <span style="display: inline-block; padding: 2px 10px; border-radius: 999px; background-color: {{ $background }}; color: {{ $color }}; font-size: 13px; font-weight: 600; line-height: 1.5;">{{ $label }}</span>.</p>
