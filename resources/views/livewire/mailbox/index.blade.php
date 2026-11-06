@php
    $thread = $this->openThreadId !== '' ? $this->thread : null;
    $list = $thread === null ? $this->threads : null;
    $state = $thread['state'] ?? $list['state'];
@endphp

<div class="flex flex-col gap-5 py-7" data-test="mailbox">
    <x-page-header :title="__('Mailbox')" :subtitle="__('Your Gmail, read live. Nothing from it is stored in the portal.')" />

    @if (session('mailbox-status'))
        <div role="status" class="rounded-lg bg-green-50 p-3 text-sm text-green-900" data-test="mailbox-status">{{ session('mailbox-status') }}</div>
    @endif

    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('Folders') }}">
        <flux:button size="sm" variant="primary" icon="pencil-square" :href="route('mailbox.compose')" wire:navigate data-test="mailbox-compose">{{ __('Write') }}</flux:button>

        @foreach (\App\Livewire\Mailbox\Index::FOLDERS as $key => $details)
            <flux:button
                size="sm"
                :variant="$folder === $key ? 'primary' : 'outline'"
                wire:click="showFolder('{{ $key }}')"
                data-test="mailbox-folder-{{ $key }}"
            >
                {{ __($details['title']) }}
            </flux:button>
        @endforeach

        <form wire:submit="runSearch" class="ms-auto flex w-full items-center gap-2 sm:w-auto" role="search">
            <flux:input wire:model="search" type="search" size="sm" maxlength="200" :placeholder="__('Search mail')" :aria-label="__('Search mail')" data-test="mailbox-search" />
            <flux:button size="sm" type="submit" icon="magnifying-glass" :aria-label="__('Search')" />
            @if ($activeSearch !== '')
                <flux:button size="sm" variant="ghost" wire:click="clearSearch" data-test="mailbox-clear-search">{{ __('Clear') }}</flux:button>
            @endif
        </form>
    </div>

    @if ($state === 'reconnect')
        <x-empty-state icon="link-slash" :title="__('Reconnect your Gmail')" :description="__('Gmail access is missing or has expired. Reconnect it in Settings, then come back.')" data-test="mailbox-state-reconnect">
            <x-slot:action>
                <flux:button variant="primary" :href="route('profile.edit')" wire:navigate>{{ __('Open settings') }}</flux:button>
            </x-slot:action>
        </x-empty-state>
    @elseif ($state === 'rate_limit')
        <x-empty-state icon="clock" :title="__('Gmail is busy')" :description="__('Too many requests were sent to Gmail. Wait a minute, then try again.')" data-test="mailbox-state-rate-limit" />
    @elseif ($state === 'outage')
        <x-empty-state icon="cloud" :title="__('Gmail could not be reached')" :description="__('This is usually brief. Try again in a moment.')" data-test="mailbox-state-outage" />
    @elseif ($thread !== null)
        <div class="flex flex-col gap-4">
            <div>
                <flux:button size="sm" variant="ghost" icon="arrow-left" wire:click="closeThread" data-test="mailbox-back">{{ __('Back to :folder', ['folder' => __(\App\Livewire\Mailbox\Index::FOLDERS[$folder]['title'])]) }}</flux:button>
            </div>

            @if ($state === 'ok')
                <h2 class="m-0 text-lg font-bold text-ink" data-test="mailbox-thread-subject">{{ $thread['subject'] !== '' ? $thread['subject'] : __('(no subject)') }}</h2>

                @foreach ($thread['messages'] as $message)
                    <x-card wire:key="message-{{ $message['id'] }}" class="p-0">
                        <details class="group" @if ($loop->last) open @endif>
                            <summary class="flex cursor-pointer flex-wrap items-center gap-x-3 gap-y-1 px-[22px] py-3.5">
                                <span class="font-semibold text-ink">{{ $message['from_name'] !== '' ? $message['from_name'] : $message['from_address'] }}</span>
                                <span class="text-[13px] text-subtle">{{ $message['from_address'] }}</span>
                                <span class="ms-auto text-[13px] text-subtle">{{ $message['date'] }}</span>
                            </summary>

                            <div class="flex flex-col gap-3 px-[22px] pb-5" x-data="{ images: false, full: false }" x-on:keydown.escape.window="full = false" x-effect="document.body.classList.toggle('overflow-hidden', full)">
                                @if ($message['mismatch'])
                                    <div role="alert" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900" data-test="mailbox-mismatch-banner">
                                        {{ __('Be careful: the sender name does not match the email address this message really came from (:address).', ['address' => $message['from_address']]) }}
                                    </div>
                                @endif

                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:button size="xs" variant="outline" icon="arrow-uturn-left" :href="route('mailbox.compose', ['mode' => 'reply', 'message' => $message['id']])" wire:navigate data-test="mailbox-reply">{{ __('Reply') }}</flux:button>
                                    <flux:button size="xs" variant="outline" icon="arrow-uturn-left" :href="route('mailbox.compose', ['mode' => 'replyAll', 'message' => $message['id']])" wire:navigate data-test="mailbox-reply-all">{{ __('Reply all') }}</flux:button>
                                    <flux:button size="xs" variant="outline" icon="arrow-uturn-right" :href="route('mailbox.compose', ['mode' => 'forward', 'message' => $message['id']])" wire:navigate data-test="mailbox-forward">{{ __('Forward') }}</flux:button>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 text-[13px] text-subtle">
                                    <span>{{ __('To: :to', ['to' => $message['to']]) }}</span>
                                    <flux:button size="xs" variant="outline" x-show="! images" x-on:click="images = true" data-test="mailbox-load-images">{{ __('Load images') }}</flux:button>
                                    <span x-show="images" x-cloak>{{ __('Remote images loaded.') }}</span>
                                    <flux:button size="xs" variant="outline" icon="arrows-pointing-out" class="ms-auto" x-on:click="full = true" data-test="mailbox-full-screen">{{ __('Open full screen') }}</flux:button>
                                </div>

                                <button type="button" x-show="full" x-cloak x-on:click="full = false" class="fixed end-4 top-4 z-[60] rounded-lg bg-plum px-4 py-2 text-sm font-semibold text-white shadow-lg" data-test="mailbox-full-screen-close">{{ __('Close full screen') }}</button>

                                <iframe
                                    sandbox="allow-popups allow-popups-to-escape-sandbox"
                                    referrerpolicy="no-referrer"
                                    loading="lazy"
                                    title="{{ __('Email content') }}"
                                    class="w-full border border-border-soft bg-white"
                                    x-bind:class="full ? 'fixed inset-0 z-50 h-dvh pt-16' : 'h-[max(24rem,calc(100dvh-16rem))] rounded-lg'"
                                    x-bind:src="images ? @js($message['body_url_with_images']) : @js($message['body_url'])"
                                    data-test="mailbox-body-frame"
                                ></iframe>
                            </div>
                        </details>
                    </x-card>
                @endforeach
            @else
                <x-empty-state icon="envelope" :title="__('This email is not available')" :description="__('It may have been moved or deleted in Gmail.')" data-test="mailbox-state-missing" />
            @endif
        </div>
    @else
        <div wire:loading.delay wire:target="showFolder, runSearch, clearSearch, nextPage, previousPage, closeThread" class="w-full">
            <x-card class="p-0">
                <ul class="m-0 flex list-none flex-col p-0" aria-hidden="true">
                    @foreach (range(1, 6) as $row)
                        <li class="flex flex-col gap-2 border-t border-border-soft px-[22px] py-4 first:border-t-0">
                            <span class="h-3 w-1/3 animate-pulse rounded bg-border-soft"></span>
                            <span class="h-3 w-2/3 animate-pulse rounded bg-border-soft"></span>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        </div>

        <div wire:loading.remove wire:target="showFolder, runSearch, clearSearch, nextPage, previousPage, closeThread">
            @if ($state === 'empty')
                <x-empty-state icon="inbox" :title="$activeSearch !== '' ? __('No matching mail') : __('Nothing here')" :description="$activeSearch !== '' ? __('Try different words.') : __('This folder is empty.')" data-test="mailbox-empty" />
            @else
                <x-panel :title="__(\App\Livewire\Mailbox\Index::FOLDERS[$folder]['title'])">
                    <ul class="m-0 flex list-none flex-col p-0">
                        @foreach ($list['rows'] as $row)
                            <li class="border-t border-border-soft first:border-t-0" wire:key="thread-{{ $row['id'] }}">
                                <button type="button" wire:click="openThread('{{ $row['id'] }}')" class="flex w-full flex-wrap items-start gap-x-4 gap-y-1 px-[22px] py-3.5 text-start hover:bg-page" data-test="mailbox-row">
                                    <span class="flex min-w-0 flex-1 basis-72 flex-col gap-0.5">
                                        <span class="truncate {{ $row['unread'] ? 'font-bold text-ink' : 'font-semibold text-ink-soft' }}">
                                            {{ $row['from'] }}@if ($row['count'] > 1) <span class="font-normal text-subtle">({{ $row['count'] }})</span>@endif
                                        </span>
                                        <span class="truncate text-[13px] {{ $row['unread'] ? 'font-bold text-ink' : 'text-ink-soft' }}">{{ $row['subject'] !== '' ? $row['subject'] : __('(no subject)') }}</span>
                                        <span class="truncate text-[13px] text-subtle">{{ $row['snippet'] }}</span>
                                    </span>
                                    <span class="shrink-0 text-[13px] text-subtle">{{ $row['date'] }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </x-panel>

                <div class="mt-4 flex items-center justify-between">
                    <flux:button size="sm" variant="outline" icon="chevron-left" wire:click="previousPage" :disabled="$previousTokens === []" data-test="mailbox-prev">{{ __('Newer') }}</flux:button>
                    <flux:button size="sm" variant="outline" icon-trailing="chevron-right" wire:click="nextPage('{{ $list['next'] }}')" :disabled="$list['next'] === ''" data-test="mailbox-next">{{ __('Older') }}</flux:button>
                </div>
            @endif
        </div>
    @endif
</div>
