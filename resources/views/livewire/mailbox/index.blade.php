@php
    $thread = $this->openThreadId !== '' ? $this->thread : null;
    $list = $thread === null ? $this->threads : null;
    $state = $thread['state'] ?? $list['state'];
@endphp

<div
    class="flex flex-col gap-5 py-7"
    data-test="mailbox"
    x-data="{
        onKey(event) {
            if (event.ctrlKey || event.metaKey || event.altKey || event.target.closest('input, textarea, select, [contenteditable]')) {
                return;
            }
            const open = document.querySelector('[data-shortcuts]');
            const key = event.key;
            if (key === 'c') {
                Livewire.navigate(@js(route('mailbox.compose')));
            } else if (key === '/') {
                event.preventDefault();
                document.querySelector('form[role=search] input')?.focus();
            } else if (open) {
                if (key === 'u' || key === 'Escape') { $wire.closeThread(); }
                else if (key === 'e' && open.dataset.archive) { $wire.archiveThread(); }
                else if (key === '#' && open.dataset.trash) { $wire.trashThread(); }
                else if (key === 'r' && open.dataset.reply) { Livewire.navigate(open.dataset.reply); }
                else if (key === 'a' && open.dataset.replyAll) { Livewire.navigate(open.dataset.replyAll); }
                else if (key === 'f' && open.dataset.forward) { Livewire.navigate(open.dataset.forward); }
            }
        },
    }"
    x-on:keydown.window="onKey($event)"
>
    <x-page-header :title="__('Mailbox')" :subtitle="__('Your Gmail, read live. Nothing from it is stored in the portal.')" />

    @if ($actionError !== '')
        <div role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-900" data-test="mailbox-action-error">{{ $actionError }}</div>
    @endif

    @if ($undoAction !== '')
        <div
            wire:key="undo-{{ $undoAction }}-{{ $undoThreadId }}"
            x-data="{ show: true }"
            x-show="show"
            x-init="setTimeout(() => { show = false; $wire.dismissUndo(); }, 10000)"
            role="status"
            class="flex items-center justify-between gap-3 rounded-lg bg-ink px-4 py-2.5 text-sm text-white"
            data-test="mailbox-undo"
        >
            <span>{{ __(\App\Livewire\Mailbox\Index::ACTIONS[$undoAction]['notice']) }}</span>
            <button type="button" class="font-semibold underline" wire:click="undoLast" data-test="mailbox-undo-button">{{ __('Undo') }}</button>
        </div>
    @endif

    @if (session('mailbox-status'))
        <div role="status" class="rounded-lg bg-green-50 p-3 text-sm text-green-900" data-test="mailbox-status">{{ session('mailbox-status') }}@if (session('mailbox-status-url')) <a href="{{ session('mailbox-status-url') }}" wire:navigate class="ms-2 font-semibold underline" data-test="mailbox-status-view">{{ __('View') }}</a>@endif</div>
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
            <div class="flex flex-wrap items-center gap-1">
                <flux:button size="sm" variant="ghost" icon="arrow-left" wire:click="closeThread" data-test="mailbox-back">{{ __('Back to :folder', ['folder' => __(\App\Livewire\Mailbox\Index::FOLDERS[$folder]['title'])]) }}</flux:button>

                @if ($state === 'ok')
                    <div class="ms-auto flex items-center gap-1">
                        @if ($folder === 'trash')
                            <flux:button size="sm" variant="ghost" icon="arrow-uturn-left" wire:click="restoreThread" data-test="mailbox-restore">{{ __('Restore') }}</flux:button>
                        @else
                            @if ($folder === 'inbox')
                                <flux:button size="sm" variant="ghost" icon="archive-box" wire:click="archiveThread" data-test="mailbox-archive">{{ __('Archive') }}</flux:button>
                            @endif
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="trashThread" wire:confirm="{{ __('Move this conversation to Trash?') }}" data-test="mailbox-trash">{{ __('Delete') }}</flux:button>
                        @endif
                    </div>
                @endif
            </div>

            @if ($state === 'ok')
                @php($lastForKeys = end($thread['messages']))
                <span hidden data-shortcuts
                    @if ($folder === 'inbox') data-archive="1" @endif
                    @if ($folder !== 'trash') data-trash="1" @endif
                    data-reply="{{ $lastForKeys['reply_url'] }}"
                    data-reply-all="{{ $lastForKeys['reply_all_url'] }}"
                    data-forward="{{ $lastForKeys['forward_url'] }}"
                ></span>
            @endif

            @if ($state === 'ok')
                <h2 class="m-0 text-lg font-bold text-ink" data-test="mailbox-thread-subject">{{ $thread['subject'] !== '' ? $thread['subject'] : __('(no subject)') }}</h2>

                <x-card class="overflow-hidden p-0" data-test="mailbox-thread">
                    @foreach ($thread['messages'] as $message)
                        <div
                            wire:key="message-{{ $message['id'] }}"
                            class="border-t border-border-soft first:border-t-0"
                            x-data="{
                                open: {{ $loop->last ? 'true' : 'false' }},
                                quoted: false,
                                details: false,
                                images: false,
                                full: false,
                                starred: @js($message['starred']),
                                height: 120,
                                onFrame(event) {
                                    const frame = this.$refs.frame;
                                    const data = event.data;
                                    if (! frame || event.source !== frame.contentWindow || ! data || data.type !== 'mailbox-height' || ! Number.isFinite(data.height)) {
                                        return;
                                    }
                                    this.height = Math.min(Math.max(Math.ceil(data.height), 40), 20000);
                                },
                                async toggleStar() {
                                    this.starred = ! this.starred;
                                    const accepted = await $wire.setStar(@js($message['id']), this.starred);
                                    if (accepted !== true) {
                                        this.starred = ! this.starred;
                                    }
                                },
                            }"
                            x-on:message.window="onFrame($event)"
                            x-on:keydown.escape.window="full = false"
                            x-effect="document.body.classList.toggle('overflow-hidden', full)"
                            data-test="mailbox-message"
                        >
                            <div class="flex items-start gap-3 px-4 py-3 sm:px-5">
                                <x-mailbox-avatar :url="$message['avatar_url']" :initials="$message['initials']" :name="$message['avatar_name']" />

                                <div class="flex min-w-0 flex-1 flex-col">
                                    <button type="button" class="flex min-w-0 flex-col text-start" x-on:click="open = ! open" x-bind:aria-expanded="open" data-test="mailbox-message-toggle">
                                        <span class="truncate font-semibold text-ink">{{ $message['from_name'] !== '' ? $message['from_name'] : $message['from_address'] }}</span>
                                        <span class="truncate text-[13px] text-subtle" x-show="! open" data-test="mailbox-message-snippet">{{ $message['snippet'] }}</span>
                                    </button>

                                    @if ($message['to_summary'] !== '')
                                        <button type="button" class="self-start text-[13px] text-subtle hover:text-ink" x-show="open" x-cloak x-on:click="details = ! details" x-bind:aria-expanded="details" data-test="mailbox-recipients-toggle">
                                            {{ $message['to_summary'] }} <span aria-hidden="true" x-text="details ? '▴' : '▾'"></span>
                                        </button>
                                    @endif
                                </div>

                                <div class="flex shrink-0 items-center gap-0.5">
                                    <span class="me-1 whitespace-nowrap text-[13px] text-subtle" x-show="! open">{{ $message['date_short'] }}</span>
                                    <span class="me-1 whitespace-nowrap text-[13px] text-subtle" x-show="open" x-cloak data-test="mailbox-message-date">
                                        <span class="sm:hidden">{{ $message['date_short'] }}</span>
                                        <span class="max-sm:hidden">{{ $message['date_full'] }}</span>
                                    </span>

                                    <span class="flex items-center" x-show="open" x-cloak>
                                        <flux:button size="sm" variant="ghost" x-on:click="toggleStar()" x-bind:aria-pressed="starred" :aria-label="__('Star')" data-test="mailbox-star">
                                            <flux:icon.star variant="outline" class="size-5" x-show="! starred" />
                                            <flux:icon.star variant="solid" class="size-5 text-amber-400" x-show="starred" x-cloak />
                                        </flux:button>
                                        <flux:button size="sm" variant="ghost" icon="arrow-uturn-left" :href="$message['reply_url']" wire:navigate :aria-label="__('Reply')" data-test="mailbox-reply" />

                                        <flux:dropdown align="end">
                                            <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" :aria-label="__('More')" data-test="mailbox-more" />

                                            <flux:menu>
                                                <flux:menu.item icon="arrow-uturn-left" :href="$message['reply_url']" wire:navigate>{{ __('Reply') }}</flux:menu.item>
                                                <flux:menu.item icon="chevron-double-left" :href="$message['reply_all_url']" wire:navigate data-test="mailbox-reply-all">{{ __('Reply all') }}</flux:menu.item>
                                                <flux:menu.item icon="arrow-uturn-right" :href="$message['forward_url']" wire:navigate data-test="mailbox-forward">{{ __('Forward') }}</flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    </span>
                                </div>
                            </div>

                            <div class="flex flex-col gap-3 px-4 pb-5 sm:pe-5 sm:ps-[68px]" x-show="open" x-cloak>
                                <dl class="m-0 grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 rounded-lg bg-page p-3 text-[13px] text-subtle" x-show="details" x-cloak data-test="mailbox-recipients">
                                    @foreach ($message['recipients'] as $row)
                                        <dt class="font-semibold">{{ $row['label'] }}</dt>
                                        <dd class="m-0 break-words">{{ $row['value'] }}</dd>
                                    @endforeach
                                    <dt class="font-semibold">{{ __('Date') }}</dt>
                                    <dd class="m-0">{{ $message['date_full'] }}</dd>
                                </dl>

                                @if ($message['mismatch'])
                                    <div role="alert" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900" data-test="mailbox-mismatch-banner">
                                        {{ __('Be careful: the sender name does not match the email address this message really came from (:address).', ['address' => $message['from_address']]) }}
                                    </div>
                                @endif

                                @if ($message['kind'] === 'text')
                                    <div class="whitespace-pre-wrap break-words text-[15px] leading-relaxed text-ink-soft" data-test="mailbox-text-body">{{ $message['text_visible'] }}</div>

                                    @if ($message['text_quoted'] !== '')
                                        <div>
                                            <button type="button" class="rounded-md bg-page px-2 text-sm leading-5 text-subtle hover:bg-border-soft" x-on:click="quoted = ! quoted" x-bind:aria-expanded="quoted" aria-label="{{ __('Show trimmed content') }}" data-test="mailbox-quoted-toggle">&hellip;</button>
                                            <div class="mt-2 whitespace-pre-wrap break-words border-s-2 border-border-soft ps-3 text-[14px] text-subtle" x-show="quoted" x-cloak data-test="mailbox-quoted-text">{{ $message['text_quoted'] }}</div>
                                        </div>
                                    @endif
                                @elseif ($message['kind'] === 'inline')
                                    <div class="break-words text-[15px] leading-relaxed text-ink-soft [&_a]:text-plum-link [&_a]:underline [&_blockquote]:border-s-2 [&_blockquote]:border-border-soft [&_blockquote]:ps-3 [&_h1]:text-xl [&_h2]:text-lg [&_ol]:list-decimal [&_ol]:ps-6 [&_p]:my-2 [&_pre]:whitespace-pre-wrap [&_ul]:list-disc [&_ul]:ps-6" data-test="mailbox-inline-body">{!! $message['html_visible'] !!}</div>

                                    @if ($message['html_quoted'] !== '')
                                        <div>
                                            <button type="button" class="rounded-md bg-page px-2 text-sm leading-5 text-subtle hover:bg-border-soft" x-on:click="quoted = ! quoted" x-bind:aria-expanded="quoted" aria-label="{{ __('Show trimmed content') }}" data-test="mailbox-quoted-toggle">&hellip;</button>
                                            <div class="mt-2 break-words border-s-2 border-border-soft ps-3 text-[14px] text-subtle [&_a]:text-plum-link [&_a]:underline [&_blockquote]:ps-3 [&_p]:my-2 [&_ul]:list-disc [&_ul]:ps-6" x-show="quoted" x-cloak data-test="mailbox-quoted-text">{!! $message['html_quoted'] !!}</div>
                                        </div>
                                    @endif
                                @else
                                    <div class="flex flex-wrap items-center gap-2 text-[13px] text-subtle">
                                        @if ($message['has_remote_images'])
                                            <flux:button size="xs" variant="outline" x-show="! images" x-on:click="images = true" data-test="mailbox-load-images">{{ __('Load images') }}</flux:button>
                                            <span x-show="images" x-cloak>{{ __('Remote images loaded.') }}</span>
                                        @endif
                                        <flux:button size="xs" variant="outline" icon="arrows-pointing-out" class="ms-auto" x-on:click="full = true" data-test="mailbox-full-screen">{{ __('Open full screen') }}</flux:button>
                                    </div>

                                    <button type="button" x-show="full" x-cloak x-on:click="full = false" class="fixed end-4 top-4 z-[60] rounded-lg bg-plum px-4 py-2 text-sm font-semibold text-white shadow-lg" data-test="mailbox-full-screen-close">{{ __('Close full screen') }}</button>

                                    <iframe
                                        x-ref="frame"
                                        sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox"
                                        referrerpolicy="no-referrer"
                                        loading="lazy"
                                        title="{{ __('Email content') }}"
                                        class="w-full bg-white"
                                        x-bind:class="full ? 'fixed inset-0 z-50 h-dvh pt-16' : 'rounded-lg'"
                                        x-bind:style="full ? '' : 'height: ' + height + 'px'"
                                        x-bind:src="images ? @js($message['body_url_with_images']) : @js($message['body_url'])"
                                        data-test="mailbox-body-frame"
                                    ></iframe>
                                @endif

                                @foreach ($message['application_tags'] as $tag)
                                    <a href="{{ $tag['url'] }}" wire:navigate class="inline-flex items-center gap-1.5 self-start rounded-full bg-page px-3 py-1 text-[13px] font-semibold text-plum-link" data-test="mailbox-application-tag">
                                        <flux:icon.document-text class="size-4" />
                                        {{ __('Application :number', ['number' => $tag['number']]) }} &middot; {{ __('Open in Forwarded to me') }}
                                    </a>
                                @endforeach

                                @if ($message['attachments'] !== [])
                                    <ul class="m-0 flex list-none flex-wrap gap-2 p-0" data-test="mailbox-attachments">
                                        @foreach ($message['attachments'] as $attachment)
                                            <li class="flex items-center gap-2 rounded-lg border border-border-soft px-3 py-1.5 text-[13px]" data-test="mailbox-attachment">
                                                <flux:icon.paper-clip class="size-4 text-subtle" />
                                                @if ($attachment['url'] !== null)
                                                    <a href="{{ $attachment['url'] }}" download class="max-w-56 truncate text-plum-link underline" data-test="mailbox-attachment-link">{{ $attachment['name'] }}</a>
                                                    <span class="text-subtle">{{ $attachment['size'] }}</span>
                                                @else
                                                    <span class="max-w-56 truncate text-ink-soft">{{ $attachment['name'] }}</span>
                                                    <span class="text-red-700" data-test="mailbox-attachment-blocked">{{ $attachment['blocked'] }}</span>
                                                    <a href="{{ $attachment['gmail_url'] }}" target="_blank" rel="noopener noreferrer" class="text-plum-link underline" data-test="mailbox-attachment-gmail">{{ __('Open in Gmail') }}</a>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </x-card>

                @php($lastMessage = end($thread['messages']))
                <div class="flex flex-wrap gap-2" data-test="mailbox-thread-actions">
                    <flux:button class="rounded-full! px-5" icon="arrow-uturn-left" :href="$lastMessage['reply_url']" wire:navigate data-test="mailbox-thread-reply">{{ __('Reply') }}</flux:button>
                    <flux:button class="rounded-full! px-5" icon="chevron-double-left" :href="$lastMessage['reply_all_url']" wire:navigate data-test="mailbox-thread-reply-all">{{ __('Reply all') }}</flux:button>
                    <flux:button class="rounded-full! px-5" icon="arrow-uturn-right" :href="$lastMessage['forward_url']" wire:navigate data-test="mailbox-thread-forward">{{ __('Forward') }}</flux:button>
                </div>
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
                                @if (isset($row['draft']))
                                <a href="{{ $row['url'] }}" wire:navigate class="flex w-full flex-wrap items-start gap-x-4 gap-y-1 px-[22px] py-3.5 text-start hover:bg-page" data-test="mailbox-row">
                                    <span class="flex min-w-0 flex-1 basis-72 flex-col gap-0.5">
                                        <span class="truncate {{ $row['unread'] ? 'font-bold text-ink' : 'font-semibold text-ink-soft' }}">
                                            {{ $row['from'] }}@if ($row['count'] > 1) <span class="font-normal text-subtle">({{ $row['count'] }})</span>@endif
                                        </span>
                                        <span class="truncate text-[13px] {{ $row['unread'] ? 'font-bold text-ink' : 'text-ink-soft' }}">{{ $row['subject'] !== '' ? $row['subject'] : __('(no subject)') }}</span>
                                        <span class="truncate text-[13px] text-subtle">{{ $row['snippet'] }}</span>
                                    </span>
                                    <span class="shrink-0 text-[13px] text-subtle">{{ $row['date'] }}</span>
                                </a>
                                @else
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
                                @endif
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
