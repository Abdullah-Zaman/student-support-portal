@props(['messages', 'viewer'])

<div class="flex flex-col" data-test="support-thread">
    @forelse ($messages as $message)
        @php($mine = $message->sender_id === $viewer->id)
        <div class="flex flex-col gap-1 border-t border-border-soft px-[22px] py-3.5 first:border-t-0 {{ $mine ? 'bg-[#FAF8F9]' : '' }}">
            <span class="text-[13px] font-semibold text-ink">{{ $mine ? __('You') : $message->sender->name }} <span class="font-normal text-subtle">&middot; {{ $message->created_at->format('j M Y, g:i A') }}</span></span>
            <p class="m-0 text-sm leading-relaxed whitespace-pre-line text-ink-soft">{{ $message->body }}</p>
            @if ($mine)
                <span class="text-xs text-subtle" data-test="support-seen">{{ $message->read_at ? __('Seen :time', ['time' => $message->read_at->format('j M Y, g:i A')]) : __('Not seen yet') }}</span>
            @endif
        </div>
    @empty
        <p class="m-0 px-[22px] py-4 text-sm text-subtle">{{ __('No replies yet.') }}</p>
    @endforelse
</div>
