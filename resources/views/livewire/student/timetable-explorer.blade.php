<div class="flex flex-col gap-6 py-8">
    <div class="flex flex-col gap-5 rounded-xl border border-zinc-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <x-superior-logo class="h-10 w-auto" />
                <div class="flex flex-col leading-tight">
                    <span class="text-base font-bold text-zinc-900">{{ __('Superior University') }}</span>
                    <span class="text-sm text-zinc-500">{{ __('SE Department Timetable') }}</span>
                </div>
            </div>

            @if ($this->stats !== null)
                <div class="relative w-full min-w-0 sm:w-80 lg:w-96">
                    <flux:icon name="magnifying-glass" variant="mini" class="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-zinc-400" />
                    <input
                        type="search"
                        wire:model.live.debounce.300ms="term"
                        maxlength="100"
                        placeholder="{{ __('Search teachers, subjects, rooms...') }}"
                        aria-label="{{ __('Search') }}"
                        data-test="explorer-search"
                        class="w-full rounded-full border border-zinc-200 bg-white py-2.5 pr-4 pl-11 text-sm text-zinc-900 shadow-sm placeholder:text-zinc-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 focus:outline-none"
                    />
                </div>
            @endif
        </div>

        <div class="flex flex-wrap items-end justify-between gap-3 border-t border-zinc-100 pt-4">
            <div class="flex flex-col gap-0.5">
                <h1 class="m-0 text-2xl font-extrabold tracking-tight text-zinc-900">{{ __('Welcome back!') }}</h1>
                <p class="m-0 text-sm text-zinc-500">{{ __('Your personalized timetable explorer') }}</p>
            </div>
            <flux:button :href="route('student.timetable')" variant="ghost" size="sm" icon="arrow-left" wire:navigate>{{ __('My timetable') }}</flux:button>
        </div>
    </div>

    @if ($this->stats === null)
        <x-empty-state icon="calendar-days" :title="__('No published timetable')" :description="__('The department timetable has not been published yet. Please check back later.')" />
    @else
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            @foreach ([
                ['label' => __('Teachers'), 'value' => $this->stats['teachers'], 'icon' => 'user-group', 'tone' => 'bg-indigo-50 text-indigo-600'],
                ['label' => __('Total Classes'), 'value' => $this->stats['classes'], 'icon' => 'calendar-days', 'tone' => 'bg-emerald-50 text-emerald-600'],
                ['label' => __('Rooms & Labs'), 'value' => $this->stats['rooms'], 'icon' => 'building-office-2', 'tone' => 'bg-amber-50 text-amber-600'],
                ['label' => __('Sections'), 'value' => $this->stats['sections'], 'icon' => 'squares-2x2', 'tone' => 'bg-rose-50 text-rose-600'],
            ] as $tile)
                <div class="flex items-center gap-3 rounded-xl border border-zinc-200 bg-white p-4 shadow-sm transition hover:border-indigo-500" wire:key="stat-{{ $loop->index }}">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full {{ $tile['tone'] }}">
                        <flux:icon :name="$tile['icon']" variant="mini" class="size-5" />
                    </span>
                    <div class="flex min-w-0 flex-col">
                        <span class="text-2xl leading-none font-extrabold text-zinc-900 tabular-nums">{{ $tile['value'] }}</span>
                        <span class="mt-1 truncate text-xs text-zinc-500">{{ $tile['label'] }}</span>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="flex flex-col gap-3">
            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('Search by') }}">
                <span class="mr-1 text-xs font-semibold tracking-wide text-zinc-500 uppercase">{{ __('Search by') }}</span>
                @foreach (['teacher' => __('Teacher'), 'subject' => __('Subject'), 'room' => __('Room'), 'section' => __('Section')] as $key => $label)
                    <button
                        type="button"
                        wire:click="$set('mode', '{{ $key }}')"
                        aria-pressed="{{ $mode === $key ? 'true' : 'false' }}"
                        class="rounded-full border px-4 py-1.5 text-sm font-semibold transition {{ $mode === $key ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-500 hover:text-indigo-600' }}"
                    >{{ $label }}</button>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('Day (optional)') }}">
                <span class="mr-1 text-xs font-semibold tracking-wide text-zinc-500 uppercase">{{ __('Day') }}</span>
                <button
                    type="button"
                    wire:click="$set('day', '')"
                    aria-pressed="{{ $day === '' ? 'true' : 'false' }}"
                    class="rounded-full border px-4 py-1.5 text-sm font-semibold transition {{ $day === '' ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-500 hover:text-indigo-600' }}"
                >{{ __('All days') }}</button>
                @foreach ($this->days as $dayNumber)
                    <button
                        type="button"
                        wire:click="$set('day', '{{ $dayNumber }}')"
                        aria-pressed="{{ $day === (string) $dayNumber ? 'true' : 'false' }}"
                        class="rounded-full border px-4 py-1.5 text-sm font-semibold transition {{ $day === (string) $dayNumber ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-500 hover:text-indigo-600' }}"
                    >{{ __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]) }}</button>
                @endforeach
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('View') }}">
            <span class="mr-1 text-xs font-semibold tracking-wide text-zinc-500 uppercase">{{ __('View') }}</span>
            @foreach (['weekly' => __('Weekly View'), 'daily' => __('Daily View'), 'list' => __('List View')] as $key => $label)
                <button
                    type="button"
                    wire:click="$set('display', '{{ $key }}')"
                    aria-pressed="{{ $display === $key ? 'true' : 'false' }}"
                    data-test="view-{{ $key }}"
                    class="rounded-full border px-4 py-1.5 text-sm font-semibold transition {{ $display === $key ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-500 hover:text-indigo-600' }}"
                >{{ $label }}</button>
            @endforeach
        </div>

        @php
            $results = $this->results;
        @endphp

        @if ($display !== 'list')
            @if ($this->gridClasses->isNotEmpty())
                @php
                    $dayNumbers = $display === 'daily'
                        ? [$this->dailyDay]
                        : array_values(array_unique([...range(1, 6), ...$this->gridClasses->where('day', 7)->pluck('day')->all()]));
                @endphp
                @if ($display === 'daily')
                    <p class="m-0 text-sm font-semibold text-zinc-700">{{ __(\App\Models\TimetableClass::DAY_NAMES[$this->dailyDay]) }}</p>
                @endif
                @if ($results !== null && $results['total'] > $results['items']->count())
                    <p class="m-0 text-sm text-subtle">{{ __('Showing the first :shown of :total matches. Narrow the search to see others.', ['shown' => $results['items']->count(), 'total' => $results['total']]) }}</p>
                @endif
                @include('livewire.student.partials.week-grid', ['classes' => $this->gridClasses, 'dayNumbers' => $dayNumbers])
            @elseif ($results !== null)
                <p class="m-0 text-sm text-subtle" data-test="no-results">{{ __('No matches found.') }}</p>
            @elseif ($display === 'daily')
                <p class="m-0 text-sm text-subtle" data-test="no-results">{{ __('No classes on this day.') }}</p>
            @else
                <p class="m-0 text-sm text-subtle">{{ __('Enter a search term to see results.') }}</p>
            @endif
        @elseif ($results === null && $this->dayOnlyClasses !== null)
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
