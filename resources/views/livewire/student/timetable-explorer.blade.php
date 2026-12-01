<div class="flex flex-col gap-6 py-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('View') }}">
            @foreach (['hub' => __('Hub'), 'teacher' => __('Teacher Timetable'), 'section' => __('Section Timetable')] as $key => $label)
                <button
                    type="button"
                    wire:click="$set('display', '{{ $key }}')"
                    aria-pressed="{{ $display === $key ? 'true' : 'false' }}"
                    data-test="view-{{ $key }}"
                    class="rounded-full border px-4 py-1.5 text-sm font-semibold transition {{ $display === $key ? 'border-indigo-600 bg-indigo-600 text-white dark:border-indigo-400 dark:bg-indigo-400 dark:text-zinc-900' : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-600 hover:text-indigo-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}"
                >{{ $label }}</button>
            @endforeach
        </div>
    </div>

    @if ($this->stats === null)
        <x-empty-state icon="calendar-days" :title="__('No published timetable')" :description="__('The department timetable has not been published yet. Please check back later.')" />
    @elseif ($display === 'teacher')
        @php
            $teachers = $this->teacherSchedules;
            $avatarColors = ['bg-indigo-600', 'bg-emerald-600', 'bg-amber-600', 'bg-blue-600', 'bg-pink-600', 'bg-teal-600'];
        @endphp

        <div class="flex flex-wrap items-center justify-between gap-4">
            <h1 class="m-0 text-2xl font-bold tracking-tight text-zinc-900 dark:text-zinc-100">{{ __('Teacher Timetable') }}</h1>
            <div class="relative w-full min-w-0 sm:w-80">
                <flux:icon name="magnifying-glass" variant="mini" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-zinc-400" />
                <input
                    type="search"
                    wire:model.live.debounce.300ms="term"
                    maxlength="100"
                    placeholder="{{ __('Search teachers...') }}"
                    aria-label="{{ __('Search teachers') }}"
                    data-test="explorer-search"
                    class="w-full rounded-lg border border-zinc-200 bg-white py-2 pr-3 pl-10 text-sm text-zinc-900 shadow-sm placeholder:text-zinc-400 focus:border-indigo-600 focus:ring-2 focus:ring-indigo-600/20 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
                />
            </div>
        </div>

        @if ($teachers->isEmpty())
            <p class="m-0 rounded-xl border border-zinc-200 bg-white p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900" data-test="no-results">{{ __('No teachers found.') }}</p>
        @elseif ($teachers->count() > 20)
            <p class="m-0 text-sm text-zinc-500">{{ __('Showing the first :shown of :total teachers. Search to narrow the list.', ['shown' => 20, 'total' => $teachers->count()]) }}</p>
        @endif

        @foreach ($teachers->take(20) as $teacher)
            <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900" data-test="teacher-card" wire:key="teacher-card-{{ $loop->index }}-{{ $teacher['name'] }}">
                <div class="flex flex-wrap items-center gap-3 px-5 py-4">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white {{ $avatarColors[$loop->index % count($avatarColors)] }}">{{ $teacher['initials'] }}</span>
                    <div class="flex min-w-0 flex-1 flex-col">
                        <h2 class="m-0 truncate text-base font-bold text-zinc-900 dark:text-zinc-100">{{ $teacher['name'] }}</h2>
                        <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ trans_choice('{1} :count Active Day|[2,*] :count Active Days', $teacher['activeDays']) }} &middot; {{ trans_choice('{1} :count Weekly Lecture|[2,*] :count Weekly Lectures', $teacher['weeklyLectures']) }}</span>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 border-t border-zinc-200 px-5 py-3 dark:border-zinc-700" role="group" aria-label="{{ __('Filter by day') }}">
                    <button
                        type="button"
                        wire:click="$set('day', '')"
                        aria-pressed="{{ $day === '' ? 'true' : 'false' }}"
                        data-test="teacher-day-all"
                        class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $day === '' ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-600 hover:text-indigo-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}"
                    >{{ __('All') }}</button>
                    @foreach ($teacher['classes']->pluck('day')->unique()->sort()->values() as $dayNumber)
                        <button
                            type="button"
                            wire:click="$set('day', '{{ $dayNumber }}')"
                            aria-pressed="{{ $day === (string) $dayNumber ? 'true' : 'false' }}"
                            data-test="teacher-day-{{ $dayNumber }}"
                            class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $day === (string) $dayNumber ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-600 hover:text-indigo-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}"
                        >{{ __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]) }}</button>
                    @endforeach
                </div>

                <div class="border-t border-zinc-200 dark:border-zinc-700">
                    @include('livewire.student.partials.class-table', ['classes' => $teacher['classes'], 'lastColumn' => 'sections'])
                </div>
            </section>
        @endforeach
    @elseif ($display === 'section')
        @php
            $sectionCards = $this->sectionSchedule;
        @endphp

        <div class="flex flex-wrap items-end justify-between gap-4">
            <h1 class="m-0 text-2xl font-bold tracking-tight text-zinc-900 dark:text-zinc-100">{{ __('Section Timetable') }}</h1>
            <div class="w-full sm:w-64">
                <flux:select wire:model.live="selectedSection" :label="__('Section')" data-test="section-select">
                    <flux:select.option value="">{{ __('All sections') }}</flux:select.option>
                    @foreach ($this->sectionsList as $sectionName)
                        <flux:select.option :value="$sectionName">{{ $sectionName }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        @if ($sectionCards->isEmpty())
            <p class="m-0 rounded-xl border border-zinc-200 bg-white p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900" data-test="no-results">{{ __('No sections found.') }}</p>
        @elseif ($sectionCards->count() > 20)
            <p class="m-0 text-sm text-zinc-500">{{ __('Showing the first :shown of :total sections. Choose a section to see one.', ['shown' => 20, 'total' => $sectionCards->count()]) }}</p>
        @endif

        @foreach ($sectionCards->take(20) as $sectionCard)
            @php
                $semester = preg_match('/-(\d{1,2})[A-Za-z]*$/', $sectionCard['name'], $semesterMatch) ? (int) $semesterMatch[1] : null;
            @endphp
            <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900" data-test="section-card" wire:key="section-card-{{ $loop->index }}-{{ $sectionCard['name'] }}">
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <div class="flex min-w-0 flex-col">
                        <h2 class="m-0 truncate text-base font-bold text-zinc-900 dark:text-zinc-100">{{ $sectionCard['name'] }}</h2>
                        <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $this->departmentName ?? __('Department') }}@if ($semester !== null) &middot; {{ __('Semester :n', ['n' => $semester]) }}@endif</span>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <span class="rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700 ring-1 ring-indigo-600/20 ring-inset">{{ trans_choice('{1} :count Active Day|[2,*] :count Active Days', $sectionCard['activeDays']) }}</span>
                        <span class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-semibold text-zinc-700 ring-1 ring-zinc-500/20 ring-inset">{{ trans_choice('{1} :count Class|[2,*] :count Classes', $sectionCard['weeklyClasses']) }}</span>
                        <span class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-semibold text-zinc-700 ring-1 ring-zinc-500/20 ring-inset">{{ trans_choice('{1} :count Teacher|[2,*] :count Teachers', $sectionCard['teacherCount']) }}</span>
                    </div>
                </div>

                <div class="border-t border-zinc-200 dark:border-zinc-700">
                    @include('livewire.student.partials.class-table', ['classes' => $sectionCard['classes'], 'lastColumn' => 'teacher'])
                </div>
            </section>
        @endforeach
    @else
        @php
            $results = $this->results;
            $links = $this->quickLinks;
            $quickActions = [
                ['label' => __('Teacher Timetable'), 'hint' => __('Any teacher\'s week'), 'icon' => 'user-group', 'wire' => "\$set('display', 'teacher')", 'href' => null],
                ['label' => __('Section Timetable'), 'hint' => __('Any section\'s week'), 'icon' => 'squares-2x2', 'wire' => "\$set('display', 'section')", 'href' => null],
                ['label' => __('Room Availability'), 'hint' => __('Who is in a room'), 'icon' => 'building-office-2', 'wire' => "\$set('mode', 'room')", 'href' => null],
                ['label' => __('Free Slots'), 'hint' => __('When a room is free'), 'icon' => 'clock', 'wire' => "\$set('mode', 'room')", 'href' => null],
                ['label' => __('My Timetable'), 'hint' => __('Your own classes'), 'icon' => 'calendar-days', 'wire' => null, 'href' => $links['timetable']],
                ['label' => __('Support'), 'hint' => __('Raise an application'), 'icon' => 'lifebuoy', 'wire' => null, 'href' => $links['support']],
            ];
            $actionClasses = 'flex items-center gap-3 rounded-xl border border-zinc-200 bg-white p-4 text-left no-underline shadow-sm transition hover:border-indigo-600 dark:border-zinc-700 dark:bg-zinc-900';
            $statTiles = [
                ['label' => __('Teachers'), 'value' => $this->stats['teachers'], 'wire' => "\$set('display', 'teacher')", 'test' => 'teachers'],
                ['label' => __('Classes'), 'value' => $this->stats['classes'], 'wire' => null, 'test' => 'classes'],
                ['label' => __('Rooms'), 'value' => $this->stats['rooms'], 'wire' => "\$set('mode', 'room')", 'test' => 'rooms'],
                ['label' => __('Sections'), 'value' => $this->stats['sections'], 'wire' => "\$set('display', 'section')", 'test' => 'sections'],
            ];
        @endphp

        <div class="flex flex-wrap items-center gap-4 rounded-xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <x-superior-logo class="h-12 w-auto" />
            <div class="flex min-w-0 flex-1 flex-col leading-tight">
                <h1 class="m-0 text-xl font-bold text-zinc-900 dark:text-zinc-100">{{ __('SE Department Timetable') }}</h1>
                <span class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Superior University') }}@if ($this->termLabel) &middot; {{ $this->termLabel }}@endif</span>
            </div>
            @if ($this->departmentName)
                <span class="rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 ring-1 ring-indigo-600/20 ring-inset dark:bg-indigo-950 dark:text-indigo-300">{{ $this->departmentName }}</span>
            @endif
        </div>

        <div class="mx-auto flex w-full max-w-xl flex-col gap-3">
            <div class="relative">
                <flux:icon name="magnifying-glass" variant="mini" class="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-zinc-400" />
                <input
                    type="search"
                    wire:model.live.debounce.300ms="term"
                    maxlength="100"
                    placeholder="{{ __('Search teachers, subjects, rooms...') }}"
                    aria-label="{{ __('Search') }}"
                    data-test="explorer-search"
                    class="w-full rounded-full border border-zinc-200 bg-white py-3 pr-4 pl-11 text-sm text-zinc-900 shadow-sm placeholder:text-zinc-400 focus:border-indigo-600 focus:ring-2 focus:ring-indigo-600/20 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
                />
            </div>
            <div class="flex flex-wrap items-center justify-center gap-2" role="group" aria-label="{{ __('Search by') }}">
                @foreach (['teacher' => __('Teacher'), 'subject' => __('Subject'), 'room' => __('Room'), 'section' => __('Section')] as $key => $label)
                    <button
                        type="button"
                        wire:click="$set('mode', '{{ $key }}')"
                        aria-pressed="{{ $mode === $key ? 'true' : 'false' }}"
                        class="rounded-full border px-4 py-1 text-sm font-semibold transition {{ $mode === $key ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-600 hover:text-indigo-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}"
                    >{{ $label }}</button>
                @endforeach
            </div>
        </div>

        @if ($results === null)
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3" data-test="quick-actions">
                @foreach ($quickActions as $action)
                    @if ($action['wire'] !== null)
                        <button type="button" wire:click="{{ $action['wire'] }}" class="{{ $actionClasses }}">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-400"><flux:icon :name="$action['icon']" variant="mini" class="size-5" /></span>
                            <span class="flex min-w-0 flex-col">
                                <span class="text-sm font-bold text-zinc-900 dark:text-zinc-100">{{ $action['label'] }}</span>
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $action['hint'] }}</span>
                            </span>
                        </button>
                    @elseif ($action['href'] !== null)
                        <a href="{{ $action['href'] }}" wire:navigate class="{{ $actionClasses }}">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-400"><flux:icon :name="$action['icon']" variant="mini" class="size-5" /></span>
                            <span class="flex min-w-0 flex-col">
                                <span class="text-sm font-bold text-zinc-900 dark:text-zinc-100">{{ $action['label'] }}</span>
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $action['hint'] }}</span>
                            </span>
                        </a>
                    @else
                        <span class="{{ $actionClasses }} cursor-not-allowed opacity-50" aria-disabled="true" title="{{ __('Not available for your role') }}">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-zinc-400"><flux:icon :name="$action['icon']" variant="mini" class="size-5" /></span>
                            <span class="flex min-w-0 flex-col">
                                <span class="text-sm font-bold text-zinc-900 dark:text-zinc-100">{{ $action['label'] }}</span>
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $action['hint'] }}</span>
                            </span>
                        </span>
                    @endif
                @endforeach
            </div>

            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                @foreach ($statTiles as $tile)
                    @if ($tile['wire'] !== null)
                        <button type="button" wire:click="{{ $tile['wire'] }}" data-test="stat-{{ $tile['test'] }}" class="flex cursor-pointer flex-col rounded-xl border border-zinc-200 bg-white p-4 text-left shadow-sm transition hover:border-indigo-600 dark:border-zinc-700 dark:bg-zinc-900">
                            <span class="text-2xl leading-none font-extrabold text-zinc-900 tabular-nums dark:text-zinc-100">{{ $tile['value'] }}</span>
                            <span class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $tile['label'] }}</span>
                        </button>
                    @else
                        <div data-test="stat-{{ $tile['test'] }}" class="flex flex-col rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                            <span class="text-2xl leading-none font-extrabold text-zinc-900 tabular-nums dark:text-zinc-100">{{ $tile['value'] }}</span>
                            <span class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $tile['label'] }}</span>
                        </div>
                    @endif
                @endforeach
            </div>

            <p class="m-0 text-center text-sm text-zinc-500" data-test="hub-hint">{{ __('Enter a search term to see results.') }}</p>
        @else
            @if ($results['items']->isEmpty())
                <p class="m-0 text-sm text-zinc-500" data-test="no-results">{{ __('No matches found.') }}</p>
            @endif

            @if ($results['total'] > $results['items']->count())
                <p class="m-0 text-sm text-zinc-500">{{ __('Showing the first :shown of :total matches. Narrow the search to see others.', ['shown' => $results['items']->count(), 'total' => $results['total']]) }}</p>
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

    <p class="m-0 border-t border-zinc-200 pt-4 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">{{ __('Superior University') }} &middot; {{ __('SE Department') }} &middot; {{ __('Timetable Explorer') }}</p>
</div>
