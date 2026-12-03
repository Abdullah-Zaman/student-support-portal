@props(['title' => null, 'heading' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta name="robots" content="noindex, nofollow">
        @include('partials.head', ['title' => $title ?? null])
    </head>
    <body class="min-h-screen bg-page antialiased">
        <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:start-3 focus:top-3 focus:z-[100] focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-plum-link focus:shadow-lg focus:outline-2 focus:outline-plum">{{ __('Skip to main content') }}</a>
        <header class="bg-plum px-4 py-4 text-white sm:px-8">
            <div class="mx-auto flex max-w-6xl items-center gap-3">
                <x-superior-logo white class="h-9 w-auto" />
                <span class="text-sm font-semibold">{{ $heading ?? __('Timetable') }}</span>
            </div>
        </header>
        <main id="main-content" tabindex="-1" class="outline-none mx-auto flex max-w-6xl flex-col gap-6 px-4 py-6 sm:px-8">
            {{ $slot }}
        </main>
        @fluxScripts(["nonce" => Vite::cspNonce()])
    </body>
</html>

