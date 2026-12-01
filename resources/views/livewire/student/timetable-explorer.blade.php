<div class="flex flex-col gap-6 py-8">
    <x-page-header
        :title="__('Department Timetable')"
        :subtitle="__('Search the full timetable by teacher, subject, room or section.')"
    >
        <x-slot:actions>
            <flux:button :href="route('student.timetable')" variant="ghost" icon="arrow-left" wire:navigate>{{ __('My timetable') }}</flux:button>
        </x-slot:actions>
    </x-page-header>

    @if ($this->stats === null)
        <x-empty-state icon="calendar-days" :title="__('No published timetable')" :description="__('The department timetable has not been published yet. Please check back later.')" />
    @else
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
            <x-stat-tile :label="__('Teachers')" :value="$this->stats['teachers']" />
            <x-stat-tile :label="__('Rooms & labs')" :value="$this->stats['rooms']" />
            <x-stat-tile :label="__('Sections')" :value="$this->stats['sections']" />
            <x-stat-tile :label="__('Subjects')" :value="$this->stats['subjects']" />
            <x-stat-tile :label="__('Classes / week')" :value="$this->stats['classes']" />
        </div>

        <x-panel :title="__('Search')">
            <div class="flex flex-col gap-4 p-[22px]">
                <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('Search by') }}">
                    @foreach (['teacher' => __('Teacher'), 'subject' => __('Subject'), 'room' => __('Room'), 'section' => __('Section')] as $key => $label)
                        <flux:button
                            size="sm"
                            :variant="$mode === $key ? 'primary' : 'ghost'"
                            wire:click="$set('mode', '{{ $key }}')"
                            :aria-pressed="$mode === $key ? 'true' : 'false'"
                        >{{ $label }}</flux:button>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-start gap-4">
                    <div class="flex min-w-0 flex-[2_1_16rem] flex-col gap-1">
                        <flux:input wire:model.live.debounce.300ms="term" :label="__('Search')" :placeholder="__('Type to search')" icon="magnifying-glass" maxlength="100" data-test="explorer-search" />
                    </div>
                    <div class="flex min-w-0 flex-1 basis-44 flex-col gap-1">
                        <flux:select wire:model.live="day" :label="__('Day (optional)')">
                            <flux:select.option value="">{{ __('All days') }}</flux:select.option>
                            @foreach ($this->days as $dayNumber)
                                <flux:select.option :value="(string) $dayNumber">{{ __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]) }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                </div>
            </div>
        </x-panel>

        @php
            $results = $this->results;
        @endphp

        @if ($results === null && $this->dayOnlyClasses !== null)
            @include('livewire.admin.timetables.partials.class-rows', ['title' => __(\App\Models\TimetableClass::DAY_NAMES[(int) $day]), 'classes' => $this->dayOnlyClasses, 'columns' => ['time', 'course', 'teacher', 'sections', 'room']])
        @elseif ($results === null)
            <p class="m-0 text-sm text-subtle">{{ __('Enter a search term to see results.') }}</p>
        @else
            @if ($results['items']->isEmpty())
                <p class="m-0 text-sm text-subtle" data-test="no-results">{{ __('No matches found.') }}</p>
            @endif

            @if ($results['total'] > $results['items']->count())
                <p class="m-0 text-sm text-subtle">{{ __('Showing the first :shown of :total matches. Narrow the search to see others.', ['shown' => $results['items']->count(), 'total' => $results['total']]) }}</p>
            @endif

            @foreach ($results['items'] as $item)
                <x-panel :title="$item['name']" wire:key="result-{{ $mode }}-{{ $loop->index }}">
                    @if ($mode === 'teacher')
                        <div class="flex flex-wrap gap-x-6 gap-y-1 border-b border-border-soft px-[22px] py-3 text-sm text-ink-soft" data-test="workload">
                            <span>{{ __('Classes per week') }}: <strong>{{ $item['total'] }}</strong></span>
                            <span>{{ __('Teaching days') }}: <strong>{{ $item['teachingDays'] }}</strong></span>
                            <span>{{ __('Free days') }}: <strong>{{ $item['freeDays'] === [] ? __('None') : collect($item['freeDays'])->map(fn ($d) => __(\App\Models\TimetableClass::DAY_NAMES[$d]))->implode(', ') }}</strong></span>
                        </div>
                        @foreach ($item['byDay'] as $dayNumber => $dayClasses)
                            @include('livewire.admin.timetables.partials.class-rows', ['title' => __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]), 'classes' => $dayClasses, 'columns' => ['time', 'course', 'coteachers', 'sections', 'room'], 'self' => $item['name']])
                        @endforeach
                    @elseif ($mode === 'room')
                        @foreach ($item['days'] as $dayNumber => $dayData)
                            @include('livewire.admin.timetables.partials.class-rows', ['title' => __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]), 'classes' => $dayData['booked'], 'columns' => ['time', 'course', 'teacher', 'sections'], 'free' => $dayData['free']])
                        @endforeach
                    @elseif ($mode === 'subject')
                        @foreach ($item['classes']->groupBy('day') as $dayNumber => $dayClasses)
                            @include('livewire.admin.timetables.partials.class-rows', ['title' => __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]), 'classes' => $dayClasses, 'columns' => ['time', 'teacher', 'sections', 'room']])
                        @endforeach
                    @else
                        @foreach ($item['classes']->groupBy('day') as $dayNumber => $dayClasses)
                            @include('livewire.admin.timetables.partials.class-rows', ['title' => __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]), 'classes' => $dayClasses, 'columns' => ['time', 'course', 'teacher', 'room']])
                        @endforeach
                    @endif
                </x-panel>
            @endforeach
        @endif
    @endif
</div>
