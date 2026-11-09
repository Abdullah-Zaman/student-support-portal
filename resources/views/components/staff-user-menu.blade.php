@php
    $user = auth()->user();
    $isHod = $user->staffRole() === \App\Enums\RoleName::Hod;
    $roleLabel = __($user->staffRole()?->fullLabel() ?? 'Admin Officer');
@endphp

<div class="relative mt-auto" x-data="{ open: false }" x-on:keydown.escape.window="open = false" x-on:click.outside="open = false">
    <button
        type="button"
        class="flex min-h-11 w-full items-center gap-3 rounded-xl bg-white/10 p-2.5 text-left text-white"
        aria-haspopup="menu"
        x-bind:aria-expanded="open.toString()"
        x-on:click="open = ! open"
        data-test="sidebar-user-menu-button"
    >
        <x-avatar :user="$user" />
        <span class="flex min-w-0 flex-1 flex-col items-start gap-1 leading-tight">
            <span class="line-clamp-2 w-full text-sm font-semibold break-words">{{ $user->name }}</span>
            @if ($isHod)
                <span class="text-xs text-white/80">{{ $roleLabel }}</span>
            @else
                <span class="rounded-full bg-[#F3E8FF] px-2 py-0.5 text-xs font-semibold text-[#4A2C42]">{{ $roleLabel }}</span>
            @endif
        </span>
        <flux:icon icon="chevron-up" variant="mini" class="size-4.5 shrink-0 text-white/80" />
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition.opacity
        role="menu"
        class="absolute inset-x-0 bottom-full z-50 mb-2 overflow-hidden rounded-xl border border-border bg-white text-ink shadow-lg"
        data-test="sidebar-user-menu"
    >
        <div class="flex items-center gap-3 border-b border-[#EFEAED] px-4 py-3">
            <x-avatar :user="$user" />
            <div class="min-w-0">
                <p class="m-0 truncate text-sm font-semibold text-ink">{{ $user->name }}</p>
                <p class="m-0 text-xs text-subtle">{{ $roleLabel }}</p>
            </div>
        </div>

        <a href="{{ route('profile.edit') }}" wire:navigate role="menuitem" class="flex min-h-11 items-center gap-2.5 px-4 text-sm text-ink-soft hover:bg-page" data-test="sidebar-profile-link">
            <flux:icon icon="user" variant="mini" class="size-4.5" />
            {{ __('My profile') }}
        </a>

        <div class="border-t border-[#EFEAED]"></div>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" role="menuitem" class="flex min-h-11 w-full cursor-pointer items-center gap-2.5 px-4 text-start text-sm font-medium text-red-700 hover:bg-red-50" data-test="logout-button">
                <flux:icon icon="arrow-right-start-on-rectangle" variant="mini" class="size-4.5" />
                {{ __('Sign out') }}
            </button>
        </form>
    </div>
</div>
