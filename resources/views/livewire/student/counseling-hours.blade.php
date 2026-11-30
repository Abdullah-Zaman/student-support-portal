<div class="flex flex-col gap-6 py-8">
    <x-page-header :title="__('Counseling Hours')" :subtitle="__('Find out when teachers are available for office visits.')" />

    <div class="min-w-0 max-w-md">
        <flux:input wire:model.live.debounce.300ms="search" :placeholder="__('Search by teacher name')" icon="magnifying-glass" data-test="counseling-search" />
    </div>

    @if ($this->schedules->isEmpty())
        <x-empty-state icon="clock" :title="$search !== '' ? __('No results') : __('No counseling hours published')" :description="$search !== '' ? __('No counseling hours match this search.') : __('Counseling hours have not been added yet. Please check back later.')" />
    @else
        @php
            $grouped = $this->schedules->groupBy('teacher_name');
        @endphp

        @foreach ($grouped as $teacherName => $teacherSchedules)
            <x-panel :title="$teacherName" wire:key="teacher-{{ md5($teacherName) }}">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[400px] border-collapse text-sm">
                        <thead>
                            <tr class="text-left text-xs font-semibold tracking-[0.06em] text-subtle uppercase">
                                <th class="px-[22px] py-2">{{ __('Day') }}</th>
                                <th class="px-3 py-2">{{ __('Time') }}</th>
                                <th class="px-[22px] py-2">{{ __('Location') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($teacherSchedules as $schedule)
                                <tr class="border-t border-border-soft" wire:key="schedule-{{ $schedule->id }}">
                                    <td class="px-[22px] py-2.5 font-semibold text-ink">{{ __($schedule->dayName()) }}</td>
                                    <td class="px-3 py-2.5 text-ink-soft tabular-nums">{{ $schedule->timeLabel() }}</td>
                                    <td class="px-[22px] py-2.5 text-ink-soft">{{ $schedule->location ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-panel>
        @endforeach
    @endif
</div>
