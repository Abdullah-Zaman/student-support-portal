@php
    $counts = $this->counts;
    $user = auth()->user();
    $scope = $user->hasRole(\App\Enums\RoleName::Dean->value) ? $user->faculty?->name : $user->department?->name;
@endphp

<div class="flex flex-col gap-6 py-7">
    @php($listUrl = route($this->routePrefix().'applications.index'))
    <x-dashboard-banner :support="$counts['awaiting'] > 0 ? trans_choice('{1} :count application is waiting for your remark.|[2,*] :count applications are waiting for your remark.', $counts['awaiting']) : null" :tiles="[
        ['href' => $listUrl.'?view=awaiting', 'label' => __('Awaiting my remark'), 'value' => $counts['awaiting'], 'main' => true],
        ['href' => $listUrl, 'label' => __('Forwarded to me'), 'value' => $counts['forwarded']],
        ['href' => $listUrl.'?view=remarked', 'label' => __('Remarked'), 'value' => $counts['remarked']],
        ['href' => $listUrl.'?view=onward', 'label' => __('Forwarded onward'), 'value' => $counts['onward']],
    ]" />

    <x-panel :title="__('Latest announcements')">
        <x-slot:actions>
            <flux:link :href="route($this->routePrefix().'announcements.index')" class="text-sm font-semibold" wire:navigate>{{ __('View all') }}</flux:link>
        </x-slot:actions>

        @forelse ($this->latestAnnouncements as $announcement)
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border-soft px-[22px] py-3.5 first:border-t-0">
                <span class="flex min-w-0 flex-col gap-0.5">
                    <span class="truncate font-semibold text-ink">{{ $announcement->title }}</span>
                    <span class="text-[13px] text-subtle">{{ $announcement->creator?->name }} · {{ $announcement->creator?->staffRole()?->label() }}</span>
                </span>
                <span class="text-[13px] whitespace-nowrap text-subtle">{{ $announcement->created_at->format('j M Y') }}</span>
            </div>
        @empty
            <x-empty-note>{{ __('No announcements yet.') }}</x-empty-note>
        @endforelse
    </x-panel>

    <x-page-header
        :title="__('Forwarded applications')"
        :subtitle="__('Applications forwarded to you for review · :scope', ['scope' => $scope])"
    >
        <x-slot:actions>
            <flux:button :href="route($this->routePrefix().'applications.index')" variant="primary" icon="inbox-arrow-down" wire:navigate>
                {{ __('Forwarded to me') }}
            </flux:button>
        </x-slot:actions>
    </x-page-header>

    <x-panel :title="__('Recently forwarded')">
        <x-slot:actions>
            <flux:link :href="route($this->routePrefix().'applications.index')" class="text-sm font-semibold" wire:navigate>{{ __('View all') }}</flux:link>
        </x-slot:actions>

        @forelse ($this->recent as $application)
            <a
                href="{{ route($this->routePrefix().'applications.show', $application) }}"
                wire:navigate
                class="flex flex-wrap items-center justify-between gap-3 border-t border-border-soft px-[22px] py-3.5 no-underline first:border-t-0"
            >
                <span class="flex min-w-0 flex-col gap-0.5">
                    <span class="truncate font-semibold text-ink">{{ $application->subject }}</span>
                    <span class="text-[13px] text-subtle tabular-nums">{{ $application->application_no }} · {{ $application->student->user->name }} · {{ $application->category->name }}</span>
                </span>
                <x-status-badge :status="$application->status" />
            </a>
        @empty
            <x-empty-note>{{ __('Nothing has been forwarded to you yet.') }}</x-empty-note>
        @endforelse
    </x-panel>
</div>
