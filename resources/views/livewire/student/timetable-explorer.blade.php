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
                ['label' => __('Teachers'), 'value' => $this->stats['teachers'], 'icon' => 'user-group', 'tone' => 'bg-indigo-50 text-indigo-600', 'wire' => "\$set('mode', 'teacher')", 'test' => 'teachers'],
                ['label' => __('Total Classes'), 'value' => $this->stats['classes'], 'icon' => 'calendar-days', 'tone' => 'bg-emerald-50 text-emerald-600', 'wire' => 'showAllClasses', 'test' => 'classes'],
                ['label' => __('Rooms & Labs'), 'value' => $this->stats['rooms'], 'icon' => 'building-office-2', 'tone' => 'bg-amber-50 text-amber-600', 'wire' => "\$set('mode', 'room')", 'test' => 'rooms'],
                ['label' => __('Sections'), 'value' => $this->stats['sections'], 'icon' => 'squares-2x2', 'tone' => 'bg-rose-50 text-rose-600', 'wire' => "\$set('mode', 'section')", 'test' => 'sections'],
            ] as $tile)
                <button type="button" wire:click="{{ $tile['wire'] }}" data-test="stat-{{ $tile['test'] }}" class="flex cursor-pointer items-center gap-3 rounded-xl border border-zinc-200 bg-white p-4 text-left shadow-sm transition hover:border-indigo-500 focus-visible:border-indigo-500 focus-visible:outline-none" wire:key="stat-{{ $loop->index }}">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full {{ $tile['tone'] }}">
                        <flux:icon :name="$tile['icon']" variant="mini" class="size-5" />
                    </span>
                    <span class="flex min-w-0 flex-col">
                        <span class="text-2xl leading-none font-extrabold text-zinc-900 tabular-nums">{{ $tile['value'] }}</span>
                        <span class="mt-1 truncate text-xs text-zinc-500">{{ $tile['label'] }}</span>
                    </span>
                </button>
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

        <div class="grid grid-cols-1 gap-5 lg:grid-cols-[1fr_300px]">
        <div class="flex min-w-0 flex-col gap-6">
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
            <div class="flex flex-wrap items-center justify-between gap-3" data-test="date-nav">
                <div class="flex items-center gap-2">
                    <button type="button" wire:click="previous" aria-label="{{ $display === 'daily' ? __('Previous day') : __('Previous week') }}" data-test="date-prev" class="flex size-9 items-center justify-center rounded-lg border border-zinc-200 bg-white text-zinc-600 transition hover:border-indigo-500 hover:text-indigo-600">
                        <flux:icon name="chevron-left" variant="mini" class="size-4" />
                    </button>
                    <span class="min-w-44 text-center text-sm font-semibold text-zinc-900" data-test="date-label" aria-live="polite">{{ $this->dateLabel }}</span>
                    <button type="button" wire:click="next" aria-label="{{ $display === 'daily' ? __('Next day') : __('Next week') }}" data-test="date-next" class="flex size-9 items-center justify-center rounded-lg border border-zinc-200 bg-white text-zinc-600 transition hover:border-indigo-500 hover:text-indigo-600">
                        <flux:icon name="chevron-right" variant="mini" class="size-4" />
                    </button>
                </div>
                <button type="button" wire:click="goToToday" data-test="date-today" class="rounded-full border border-indigo-200 bg-indigo-50 px-4 py-1.5 text-sm font-semibold text-indigo-600 transition hover:border-indigo-500">{{ __('Today') }}</button>
            </div>

            @if ($this->gridClasses->isNotEmpty())
                @php
                    $dayNumbers = $display === 'daily'
                        ? [$this->dailyDay]
                        : array_values(array_unique([...range(1, 6), ...$this->gridClasses->where('day', 7)->pluck('day')->all()]));
                @endphp
                @if ($results !== null && $results['total'] > $results['items']->count())
                    <p class="m-0 text-sm text-subtle">{{ __('Showing the first :shown of :total matches. Narrow the search to see others.', ['shown' => $results['items']->count(), 'total' => $results['total']]) }}</p>
                @endif
                @include('livewire.student.partials.week-grid', ['classes' => $this->gridClasses, 'dayNumbers' => $dayNumbers, 'weekStart' => $this->weekStart])
            @elseif ($results !== null)
                <p class="m-0 text-sm text-subtle" data-test="no-results">{{ __('No matches found.') }}</p>
            @elseif ($display === 'daily')
                <p class="m-0 text-sm text-subtle" data-test="no-results">{{ __('No classes on this day.') }}</p>
            @else
                <p class="m-0 text-sm text-subtle">{{ __('Enter a search term to see results.') }}</p>
            @endif
        @elseif ($results === null && $this->dayOnlyClasses !== null)
            @include('livewire.admin.timetables.partials.class-rows', ['title' => __(\App\Models\TimetableClass::DAY_NAMES[(int) $day]), 'classes' => $this->dayOnlyClasses, 'columns' => ['time', 'course', 'teacher', 'sections', 'room']])
        @elseif ($results === null && $showAll)
            @foreach ($this->allClasses->groupBy('day') as $dayNumber => $dayClasses)
                @include('livewire.admin.timetables.partials.class-rows', ['title' => __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]), 'classes' => $dayClasses, 'columns' => ['time', 'course', 'teacher', 'sections', 'room']])
            @endforeach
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
        </div>

        <aside class="flex min-w-0 flex-col gap-5" data-test="explorer-sidebar">
            @php
                $dotColors = ['bg-emerald-500', 'bg-indigo-500', 'bg-orange-500', 'bg-blue-500', 'bg-pink-500', 'bg-teal-500'];
                $links = $this->quickLinks;
                $quickActions = [
                    ['label' => __('My Timetable'), 'icon' => 'calendar-days', 'href' => $links['timetable'], 'wire' => null],
                    ['label' => __('Check Rooms'), 'icon' => 'building-office-2', 'href' => null, 'wire' => "\$set('mode', 'room')"],
                    ['label' => __('Find Teacher'), 'icon' => 'user-group', 'href' => null, 'wire' => "\$set('mode', 'teacher')"],
                    ['label' => __('Free Slots'), 'icon' => 'clock', 'href' => null, 'wire' => 'showFreeSlots'],
                    ['label' => __('Counseling'), 'icon' => 'chat-bubble-left-right', 'href' => $links['counseling'], 'wire' => null],
                    ['label' => __('Support'), 'icon' => 'lifebuoy', 'href' => $links['support'], 'wire' => null],
                ];
                $actionClasses = 'flex flex-col items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-1 py-3 text-center text-xs font-semibold text-zinc-700 no-underline transition hover:border-indigo-500 hover:text-indigo-600';
            @endphp

            <section class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm" data-test="upcoming-classes">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <h2 class="m-0 text-sm font-bold text-zinc-900">{{ $this->showsOwnClasses ? __('My Upcoming Classes') : __('Upcoming Classes') }}</h2>
                    @if ($links['timetable'])
                        <a href="{{ $links['timetable'] }}" wire:navigate class="text-xs font-semibold text-indigo-600 no-underline hover:underline">{{ __('View All') }}</a>
                    @endif
                </div>
                @forelse ($this->upcoming as $entry)
                    @php
                        $upcomingClass = $entry['class'];
                    @endphp
                    <div class="flex items-center gap-3 border-t border-zinc-100 py-2.5 first:border-t-0" wire:key="upcoming-{{ $upcomingClass->id }}-{{ $entry['daysAhead'] }}">
                        <span class="size-2.5 shrink-0 rounded-full {{ $dotColors[$upcomingClass->paletteIndex(count($dotColors))] }}"></span>
                        <div class="flex min-w-0 flex-1 flex-col">
                            <span class="truncate text-sm font-bold text-zinc-900" title="{{ $upcomingClass->course }}">{{ $upcomingClass->baseCourseName() }}</span>
                            <span class="truncate text-xs text-zinc-500">
                                @if ($entry['daysAhead'] > 0)
                                    {{ $entry['daysAhead'] === 1 ? __('Tomorrow') : __($upcomingClass->dayName()) }} &middot;
                                @endif
                                {{ $upcomingClass->type?->label() }}{{ $upcomingClass->type !== null ? ' · ' : '' }}{{ $upcomingClass->timeLabel() }}
                            </span>
                        </div>
                        @if ($upcomingClass->room)
                            <span class="max-w-24 shrink-0 truncate rounded-md bg-zinc-100 px-2 py-0.5 text-xs font-semibold text-zinc-600" title="{{ $upcomingClass->room }}">{{ $upcomingClass->room }}</span>
                        @endif
                    </div>
                @empty
                    <p class="m-0 text-sm text-zinc-500" data-test="no-upcoming">{{ __('No upcoming classes this week.') }}</p>
                @endforelse
            </section>

            <section class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm" data-test="quick-actions">
                <h2 class="m-0 mb-3 text-sm font-bold text-zinc-900">{{ __('Quick Actions') }}</h2>
                <div class="grid grid-cols-3 gap-2">
                    @foreach ($quickActions as $action)
                        @if ($action['wire'] !== null)
                            <button type="button" wire:click="{{ $action['wire'] }}" class="{{ $actionClasses }}">
                                <flux:icon :name="$action['icon']" variant="mini" class="size-5 text-indigo-600" />
                                {{ $action['label'] }}
                            </button>
                        @elseif ($action['href'] !== null)
                            <a href="{{ $action['href'] }}" wire:navigate class="{{ $actionClasses }}">
                                <flux:icon :name="$action['icon']" variant="mini" class="size-5 text-indigo-600" />
                                {{ $action['label'] }}
                            </a>
                        @else
                            <span class="{{ str_replace(['hover:border-indigo-500', 'hover:text-indigo-600', 'bg-white'], ['', '', 'bg-zinc-50'], $actionClasses) }} cursor-not-allowed opacity-50" aria-disabled="true" title="{{ __('Not available for your role') }}">
                                <flux:icon :name="$action['icon']" variant="mini" class="size-5 text-zinc-400" />
                                {{ $action['label'] }}
                            </span>
                        @endif
                    @endforeach
                </div>
            </section>

            <section class="rounded-xl border border-zinc-200 bg-white p-5 shadow-sm" data-test="faculty-directory">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <h2 class="m-0 text-sm font-bold text-zinc-900">{{ __('Faculty Directory') }}</h2>
                    <button type="button" wire:click="$set('mode', 'teacher')" class="text-xs font-semibold text-indigo-600 hover:underline">{{ __('See All') }}</button>
                </div>
                @forelse ($this->busiestTeachers as $teacher)
                    @php
                        $initials = \Illuminate\Support\Str::of($teacher['name'])
                            ->replaceMatches('/^(mr|mrs|ms|miss|dr|prof|engr)\.?\s*/i', '')
                            ->explode(' ')->filter()->take(2)
                            ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
                    @endphp
                    <button type="button" wire:click='searchTeacher(@js($teacher['name']))' class="flex w-full items-center gap-3 border-t border-zinc-100 py-2.5 text-left first:border-t-0 hover:opacity-80" wire:key="faculty-{{ $loop->index }}">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-linear-to-br from-indigo-500 to-violet-600 text-xs font-bold text-white">{{ $initials }}</span>
                        <span class="flex min-w-0 flex-1 flex-col">
                            <span class="truncate text-sm font-bold text-zinc-900">{{ $teacher['name'] }}</span>
                            @if ($this->departmentName)
                                <span class="truncate text-xs text-zinc-500">{{ $this->departmentName }}</span>
                            @endif
                        </span>
                        <span class="shrink-0 text-xs font-semibold text-zinc-600">{{ trans_choice('{1} :count class|[2,*] :count classes', $teacher['total']) }}</span>
                    </button>
                @empty
                    <p class="m-0 text-sm text-zinc-500">{{ __('No teachers in this timetable.') }}</p>
                @endforelse
            </section>
        </aside>
        </div>
    @endif
</div>
