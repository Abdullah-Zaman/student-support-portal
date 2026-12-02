@props(['logo' => null])
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
<table align="center" cellpadding="0" cellspacing="0" role="presentation" style="margin: 0 auto;"><tr><td style="padding-right: 12px; vertical-align: middle;"><img src="{{ asset('images/superior-logo.svg') }}" alt="Superior University" width="48" style="width: 48px; height: auto; display: block; border: 0;"></td><td style="text-align: left; vertical-align: middle;"><span class="header-title">Superior University</span><br><span class="header-subtitle">Software Engineering Department</span></td></tr></table>
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
{{ __('Superior University — Software Engineering Department') }}

{{ __('This is an automated notification. Please do not reply to this email.') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
