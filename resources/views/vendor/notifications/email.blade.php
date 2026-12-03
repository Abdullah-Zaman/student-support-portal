<x-mail::message>
{{-- Greeting, or the one-line status update of a student notification --}}
@if (isset($statusLabel))
<x-mail::status-line :name="$firstName" :number="$applicationNo" :label="$statusLabel" :tone="$statusTone" />

@elseif (! empty($greeting))
# {{ $greeting }}
@else
@if ($level === 'error')
# @lang('Whoops!')
@else
# @lang('Hello!')
@endif
@endif

{{-- Intro Lines --}}
@unless (isset($statusLabel))
@foreach ($introLines as $line)
{{ $line }}

@endforeach
@endunless

{{-- Application number with its subject underneath --}}
@isset($applicationNo)
<x-mail::application :number="$applicationNo" :subject="$applicationSubject ?? null" />

@endisset
{{-- Admin message or info/document request, above the button --}}
@if (! empty($adminMessage))
<x-mail::highlight :title="__('Message from the Admin Office:')" :body="$adminMessage" />

@endif
{{-- Action Button --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Salutation --}}
@if (! empty($salutation))
{{ $salutation }}
@elseif (! isset($statusLabel))
@lang('Regards,')<br>
{{ config('app.name') }}
@endif

{{-- Subcopy --}}
@if (isset($actionText) && empty($hideLinkFallback))
<x-slot:subcopy>
@lang(
    "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\n".
    'into your web browser:',
    [
        'actionText' => $actionText,
    ]
) <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endif
</x-mail::message>
