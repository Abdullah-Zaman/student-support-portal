<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-page antialiased">
        <x-request-status />
        <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:start-3 focus:top-3 focus:z-[100] focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-plum-link focus:shadow-lg focus:outline-2 focus:outline-plum">{{ __('Skip to main content') }}</a>
        <div class="flex min-h-screen flex-wrap">
            <section class="flex flex-1 basis-[520px] flex-col justify-between gap-8 bg-plum-dark p-8 text-white sm:p-10 lg:min-h-0">
                <span class="text-[13px] font-semibold tracking-[0.08em] text-white/72 uppercase">Department of Software Engineering</span>

                <div class="flex max-w-[520px] flex-col gap-5">
                    <x-superior-logo white class="h-11 w-auto" />

                    <h1 class="font-display m-0 text-[40px] leading-[1.1] font-medium tracking-tight">Student Support Portal</h1>

                    <p class="m-0 text-base leading-relaxed text-white/82">
                        Submit your application online, follow every step of its progress, and hear back from the Admin Office without a single trip to the counter.
                    </p>

                    <div class="flex flex-col gap-3 pt-1">
                        <div class="flex items-start gap-3.5">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/10">
                                <flux:icon icon="document-text" variant="outline" class="size-4.5 text-white" />
                            </span>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-[15px] font-semibold">One application, one tracking number</span>
                                <span class="text-sm text-white/70">Every request gets an ID like SE-2026-000124.</span>
                            </div>
                        </div>
                        <div class="flex items-start gap-3.5">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/10">
                                <flux:icon icon="clock" variant="outline" class="size-4.5 text-white" />
                            </span>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-[15px] font-semibold">A clear timeline</span>
                                <span class="text-sm text-white/70">See when it was reviewed, updated and resolved.</span>
                            </div>
                        </div>
                        <div class="flex items-start gap-3.5">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/10">
                                <flux:icon icon="envelope" variant="outline" class="size-4.5 text-white" />
                            </span>
                            <div class="flex flex-col gap-0.5">
                                <span class="text-[15px] font-semibold">Updates on your university email</span>
                                <span class="text-sm text-white/70">You are notified the moment anything changes.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <span class="text-[13px] text-white/60">&copy; {{ now()->year }} Superior University, Lahore</span>
            </section>

            <main id="main-content" tabindex="-1" class="flex flex-1 basis-[480px] items-center justify-center p-6 outline-none sm:px-12 sm:py-6">
                <div class="w-full max-w-[420px]">
                    {{ $slot }}
                </div>
            </main>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts(["nonce" => Vite::cspNonce()])
    </body>
</html>
