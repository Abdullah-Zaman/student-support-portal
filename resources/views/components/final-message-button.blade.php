@props([
    'application',
])

@php
    $final = $application->finalMessage();
    $titleId = 'final-message-title-'.$application->id;
@endphp

@if ($final)
    <div
        x-data="{ open: false }"
        x-on:keydown.escape.window="open = false"
        class="inline-flex"
        data-test="final-message"
    >
        <button
            type="button"
            x-on:click="open = true"
            aria-haspopup="dialog"
            class="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-lg border border-border-input bg-white px-3 text-[13px] font-semibold text-plum-dark hover:bg-[#FAF8F9] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-plum"
        >
            <flux:icon icon="chat-bubble-left-ellipsis" variant="micro" class="size-4" />
            {{ __('View final message') }}
        </button>

        <template x-teleport="body">
            <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-black/40" x-on:click="open = false" aria-hidden="true"></div>

                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="{{ $titleId }}"
                    x-trap.noscroll="open"
                    class="relative flex max-h-full w-full max-w-lg flex-col gap-4 overflow-y-auto rounded-[14px] border border-border bg-white p-6 shadow-xl"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div class="flex flex-col gap-0.5">
                            <h2 id="{{ $titleId }}" class="m-0 text-lg font-bold text-ink">{{ __('Final message') }}</h2>
                            <span class="text-[13px] text-subtle tabular-nums">{{ $application->application_no }}</span>
                        </div>
                        <button type="button" x-on:click="open = false" class="flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-subtle hover:bg-[#F6F4F5]" aria-label="{{ __('Close') }}">
                            <flux:icon icon="x-mark" variant="micro" class="size-4" />
                        </button>
                    </div>

                    <div class="rounded-[10px] border border-border-soft bg-[#FAF8F9] px-4 py-3.5">
                        @if ($final['body'] !== null)
                            <span class="block text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ $final['label'] }}</span>
                            <p class="m-0 mt-1 text-[15px] leading-relaxed whitespace-pre-line text-ink-soft">{{ $final['body'] }}</p>
                            @if ($final['at'])
                                <span class="mt-2 block text-[13px] text-subtle">{{ $final['at']->format('j F Y, g:i A') }}</span>
                            @endif
                        @else
                            <p class="m-0 text-[15px] text-ink-soft">{{ __('No message was added.') }}</p>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2">
                        {{ $actions ?? '' }}
                        <flux:button :href="route('student.applications.show', $application)" wire:navigate variant="primary" size="sm">
                            {{ __('Open full application') }}
                        </flux:button>
                    </div>
                </div>
            </div>
        </template>
    </div>
@endif
