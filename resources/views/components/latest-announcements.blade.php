@props(['announcements', 'href'])

<x-panel :title="__('Latest announcements')">
    <x-slot:actions>
        <flux:link :href="$href" class="text-sm font-semibold" wire:navigate>{{ __('View all') }}</flux:link>
    </x-slot:actions>

    @forelse ($announcements as $announcement)
        <a href="{{ $href }}?open={{ $announcement->ulid }}" wire:navigate class="flex flex-wrap items-start justify-between gap-3 border-t border-border-soft px-[22px] py-3.5 no-underline first:border-t-0 hover:bg-[#FAF8F9]">
            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="truncate font-semibold text-ink">{{ $announcement->title }}</span>
                <span class="line-clamp-2 text-sm text-ink-soft">{{ $announcement->body }}</span>
                <span class="text-[13px] text-subtle">{{ $announcement->creator?->name }} · {{ $announcement->creator?->staffRole()?->label() }}</span>
            </span>
            <span class="text-[13px] whitespace-nowrap text-subtle">{{ $announcement->created_at->format('j M Y') }}</span>
        </a>
    @empty
        <x-empty-note>{{ __('No announcements yet.') }}</x-empty-note>
    @endforelse
</x-panel>
