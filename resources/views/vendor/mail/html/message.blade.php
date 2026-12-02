@props(['logo' => null])
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
<img src="{{ asset('images/superior-logo-white.png') }}" alt="Superior University" width="96" height="28" style="display: block; width: 96px; height: auto; margin: 0 auto 8px; border: 0;"><span class="header-subtitle">Software Engineering Department</span>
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
