<div wire:poll.15s.visible>
    @if ($this->unread)
        @php($message = $this->unread)
        <div class="fixed inset-x-4 bottom-4 z-40 ms-auto flex max-w-md flex-col gap-3 rounded-[14px] border border-border bg-white p-5 shadow-xl" role="dialog" aria-label="{{ __('New support reply') }}" data-test="support-reply-popup">
            <div class="flex items-start justify-between gap-3">
                <div class="flex min-w-0 flex-col gap-0.5">
                    <span class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('New reply') }}@if ($this->unreadTotal > 1) &middot; {{ __(':count unread', ['count' => $this->unreadTotal]) }}@endif</span>
                    <span class="truncate text-sm font-semibold text-ink">{{ $message->supportRequest->subject }}</span>
                    <span class="text-[13px] text-subtle">{{ $message->sender->name }} &middot; {{ $message->created_at->diffForHumans() }}</span>
                </div>
            </div>

            <p class="m-0 max-h-40 overflow-y-auto text-sm leading-relaxed whitespace-pre-line text-ink-soft" data-test="support-popup-body">{{ $message->body }}</p>

            @can('reply', $message->supportRequest)
                <flux:textarea wire:model="reply" rows="2" maxlength="2000" :placeholder="__('Write a reply...')" aria-label="{{ __('Reply') }}" />
            @endcan

            <div class="flex flex-wrap justify-end gap-2">
                <flux:button size="sm" wire:click="markAsRead" wire:loading.attr="disabled" wire:target="markAsRead" data-test="support-popup-mark-read">{{ __('Mark as read') }}</flux:button>
                @can('reply', $message->supportRequest)
                    <flux:button size="sm" variant="primary" wire:click="sendReply" wire:loading.attr="disabled" wire:target="sendReply" data-test="support-popup-reply">{{ __('Reply') }}</flux:button>
                @endcan
            </div>
        </div>
    @endif
</div>
