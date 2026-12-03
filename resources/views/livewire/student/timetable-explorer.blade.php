<div class="flex flex-col gap-6 py-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('View') }}">
            @foreach (['hub' => __('Hub'), 'teacher' => __('Teacher Timetable'), 'section' => __('Section Timetable'), 'rooms' => __('Room Availability'), 'free-slots' => __('Free Slots')] as $key => $label)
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
    @elseif ($display === 'rooms')
        @php
            $roomCards = $this->roomAvailability;
            $dayBadges = [
                1 => 'bg-blue-50 text-blue-700 ring-blue-600/20',
                2 => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
                3 => 'bg-amber-50 text-amber-700 ring-amber-600/20',
                4 => 'bg-pink-50 text-pink-700 ring-pink-600/20',
                5 => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
                6 => 'bg-teal-50 text-teal-700 ring-teal-600/20',
            ];
        @endphp

        <div class="flex flex-wrap items-end justify-between gap-4">
            <h1 class="m-0 text-2xl font-bold tracking-tight text-zinc-900 dark:text-zinc-100">{{ __('Room Availability') }}</h1>
            <div class="flex w-full flex-wrap items-end gap-2 sm:w-auto">
                <div class="w-full sm:w-64">
                    <flux:select wire:model.live="selectedRoom" :label="__('Room')" data-test="room-select">
                        <flux:select.option value="">{{ __('All rooms') }}</flux:select.option>
                        @foreach ($this->roomsList as $roomName)
                            <flux:select.option :value="$roomName">{{ $roomName }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                @if ($selectedRoom !== '')
                    <button type="button" wire:click="clearRoom" data-test="room-clear" class="rounded-full border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-600 hover:border-indigo-600 hover:text-indigo-600 dark:border-zinc-700 dark:bg-zinc-900">{{ __('Clear') }}</button>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('Filter by day') }}">
            <button type="button" wire:click="$set('day', '')" aria-pressed="{{ $day === '' ? 'true' : 'false' }}" class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $day === '' ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-600 hover:text-indigo-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}">{{ __('All days') }}</button>
            @foreach ($this->days as $dayNumber)
                <button type="button" wire:click="$set('day', '{{ $dayNumber }}')" aria-pressed="{{ $day === (string) $dayNumber ? 'true' : 'false' }}" data-test="room-day-{{ $dayNumber }}" class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $day === (string) $dayNumber ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-600 hover:text-indigo-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}">{{ __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]) }}</button>
            @endforeach
        </div>

        @if ($roomCards->isEmpty())
            <p class="m-0 rounded-xl border border-zinc-200 bg-white p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900" data-test="no-results">{{ __('No rooms found.') }}</p>
        @elseif ($roomCards->count() > 15)
            <p class="m-0 text-sm text-zinc-500">{{ __('Showing the first :shown of :total rooms. Choose a room to filter.', ['shown' => 15, 'total' => $roomCards->count()]) }}</p>
        @endif

        @foreach ($roomCards->take(15) as $roomCard)
            <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900" data-test="room-card" wire:key="room-card-{{ $loop->index }}-{{ $roomCard['name'] }}">
                <div class="flex flex-wrap items-center gap-3 px-5 py-4">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-orange-50 text-orange-600"><flux:icon name="building-office-2" variant="mini" class="size-5" /></span>
                    <div class="flex min-w-0 flex-1 flex-col">
                        <h2 class="m-0 truncate text-base font-bold text-zinc-900 dark:text-zinc-100">{{ $roomCard['name'] }}</h2>
                        @if ($roomCard['floor'])
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $roomCard['floor'] }}</span>
                        @endif
                    </div>
                    <span class="rounded-full bg-orange-50 px-2.5 py-1 text-xs font-semibold text-orange-700 ring-1 ring-orange-600/20 ring-inset">{{ trans_choice('{1} :count class this week|[2,*] :count classes this week', $roomCard['totalClasses']) }}</span>
                </div>

                @foreach ($roomCard['days'] as $dayNumber => $dayData)
                    <div class="flex flex-col gap-2 border-t border-zinc-200 px-5 py-3 sm:flex-row sm:items-start dark:border-zinc-700" wire:key="room-{{ $loop->parent->index }}-day-{{ $dayNumber }}">
                        <span class="inline-flex w-24 shrink-0 self-start rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $dayBadges[$dayNumber] ?? 'bg-zinc-100 text-zinc-700 ring-zinc-500/20' }}">{{ __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]) }}</span>
                        <div class="flex min-w-0 flex-1 flex-wrap gap-1.5">
                            @foreach ($dayData['booked'] as $bookedClass)
                                <span class="inline-flex items-center gap-1.5 rounded-md bg-zinc-100 px-2 py-1 text-xs text-zinc-700 ring-1 ring-zinc-500/20 ring-inset" title="{{ $bookedClass->course }} &middot; {{ $bookedClass->teacher ?? '—' }}" data-test="booked-slot">
                                    <span class="font-semibold tabular-nums">{{ $bookedClass->timeLabel() }}</span>
                                    <span>{{ $bookedClass->baseCourseName() }}</span>
                                </span>
                            @endforeach
                            @foreach ($dayData['free'] as $freeSlot)
                                <span class="inline-flex items-center rounded-md bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-600/20 ring-inset tabular-nums" data-test="free-slot">{{ $freeSlot }}</span>
                            @endforeach
                            @if ($dayData['booked']->isEmpty() && $dayData['free'] === [])
                                <span class="text-xs text-zinc-400">—</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </section>
        @endforeach
    @elseif ($display === 'free-slots')
        @php
            $slotCards = $this->freeSlotResults;
            $shownSlots = $selectedTime === '' ? $slotCards->take(12) : $slotCards;
            $dayBadges = [
                1 => 'bg-blue-50 text-blue-700 ring-blue-600/20',
                2 => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
                3 => 'bg-amber-50 text-amber-700 ring-amber-600/20',
                4 => 'bg-pink-50 text-pink-700 ring-pink-600/20',
                5 => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
                6 => 'bg-teal-50 text-teal-700 ring-teal-600/20',
            ];
        @endphp

        <div class="flex flex-wrap items-end justify-between gap-4">
            <h1 class="m-0 text-2xl font-bold tracking-tight text-zinc-900 dark:text-zinc-100">{{ __('Free Slots') }}</h1>
            <div class="flex w-full flex-wrap items-end gap-2 sm:w-auto">
                <div class="w-full sm:w-64">
                    <flux:select wire:model.live="selectedTime" :label="__('Time slot')" data-test="time-select">
                        <flux:select.option value="">{{ __('All time slots') }}</flux:select.option>
                        @foreach ($this->timeSlotsList as $slotOption)
                            <flux:select.option :value="$slotOption['value']">{{ $slotOption['label'] }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                @if ($selectedTime !== '')
                    <button type="button" wire:click="clearTimeSlot" data-test="time-clear" class="rounded-full border border-zinc-200 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-600 hover:border-indigo-600 hover:text-indigo-600 dark:border-zinc-700 dark:bg-zinc-900">{{ __('Clear') }}</button>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('Filter by day') }}">
            <button type="button" wire:click="$set('day', '')" aria-pressed="{{ $day === '' ? 'true' : 'false' }}" class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $day === '' ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-600 hover:text-indigo-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}">{{ __('All days') }}</button>
            @foreach ($this->days as $dayNumber)
                <button type="button" wire:click="$set('day', '{{ $dayNumber }}')" aria-pressed="{{ $day === (string) $dayNumber ? 'true' : 'false' }}" data-test="free-day-{{ $dayNumber }}" class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $day === (string) $dayNumber ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-600 hover:text-indigo-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}">{{ __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]) }}</button>
            @endforeach
        </div>

        @if ($slotCards->isEmpty())
            <p class="m-0 rounded-xl border border-zinc-200 bg-white p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900" data-test="no-results">{{ __('No free slots found.') }}</p>
        @elseif ($slotCards->count() > $shownSlots->count())
            <p class="m-0 text-sm text-zinc-500">{{ __('Showing the first :shown of :total slots. Choose a day or a time slot to narrow them.', ['shown' => $shownSlots->count(), 'total' => $slotCards->count()]) }}</p>
        @endif

        @foreach ($shownSlots as $slotCard)
            <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900" data-test="free-slot-card" wire:key="slot-card-{{ $slotCard['day'] }}-{{ $slotCard['slot'] }}">
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $dayBadges[$slotCard['day']] ?? 'bg-zinc-100 text-zinc-700 ring-zinc-500/20' }}">{{ __(\App\Models\TimetableClass::DAY_NAMES[$slotCard['day']]) }}</span>
                        <h2 class="m-0 text-xl font-extrabold tracking-tight text-zinc-900 tabular-nums dark:text-zinc-100">{{ $slotCard['label'] }}</h2>
                    </div>
                    <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-600/20 ring-inset" data-test="free-count">{{ __(':free of :total rooms free', ['free' => $slotCard['freeCount'], 'total' => $slotCard['totalRooms']]) }}</span>
                </div>

                <div class="flex flex-wrap gap-1.5 border-t border-zinc-200 px-5 py-3 dark:border-zinc-700">
                    @forelse ($slotCard['freeRooms'] as $freeRoom)
                        <button type="button" wire:click='selectRoom(@js($freeRoom))' class="rounded-md bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-600/20 ring-inset hover:bg-emerald-100" data-test="free-room">{{ $freeRoom }}</button>
                    @empty
                        <span class="text-xs text-zinc-500">{{ __('Every room is taken.') }}</span>
                    @endforelse
                </div>

                @if ($slotCard['occupiedRooms'] !== [])
                    <details class="border-t border-zinc-200 px-5 py-3 dark:border-zinc-700" @if ($selectedTime !== '') open @endif>
                        <summary class="cursor-pointer text-xs font-semibold text-zinc-500 select-none">{{ trans_choice('{1} :count room is taken|[2,*] :count rooms are taken', count($slotCard['occupiedRooms'])) }}</summary>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($slotCard['occupiedRooms'] as $takenRoom)
                                <span class="rounded-md bg-zinc-100 px-1.5 py-0.5 text-[11px] text-zinc-500 ring-1 ring-zinc-500/20 ring-inset" data-test="occupied-room">{{ $takenRoom }}</span>
                            @endforeach
                        </div>
                    </details>
                @endif
            </section>
        @endforeach
    @else
        @php
            $results = $this->results;
            $quickActions = [
                ['label' => __('Teacher Timetable'), 'hint' => __('Any teacher\'s week'), 'icon' => 'user-group', 'wire' => "\$set('display', 'teacher')"],
                ['label' => __('Section Timetable'), 'hint' => __('Any section\'s week'), 'icon' => 'squares-2x2', 'wire' => "\$set('display', 'section')"],
                ['label' => __('Room Availability'), 'hint' => __('Who is in a room'), 'icon' => 'building-office-2', 'wire' => "\$set('display', 'rooms')"],
                ['label' => __('Free Slots'), 'hint' => __('Which rooms are free'), 'icon' => 'clock', 'wire' => "\$set('display', 'free-slots')"],
                ['label' => __('My Timetable'), 'hint' => $this->mySection ? __('Your section: :section', ['section' => $this->mySection]) : __('Pick your section'), 'icon' => 'calendar-days', 'wire' => 'myTimetable'],
            ];
            if (! $this->offersMyTimetable) {
                array_pop($quickActions);
            }
            $actionClasses = 'flex items-center gap-3 rounded-xl border border-zinc-200 bg-white p-4 text-left no-underline shadow-sm transition hover:border-indigo-600 dark:border-zinc-700 dark:bg-zinc-900';
            $statTiles = [
                ['label' => __('Teachers'), 'value' => $this->stats['teachers'], 'wire' => "\$set('display', 'teacher')", 'test' => 'teachers'],
                ['label' => __('Classes'), 'value' => $this->stats['classes'], 'wire' => null, 'test' => 'classes'],
                ['label' => __('Rooms'), 'value' => $this->stats['rooms'], 'wire' => "\$set('display', 'rooms')", 'test' => 'rooms'],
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
                    <button type="button" wire:click="{{ $action['wire'] }}" class="{{ $actionClasses }}">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-400"><flux:icon :name="$action['icon']" variant="mini" class="size-5" /></span>
                        <span class="flex min-w-0 flex-col">
                            <span class="text-sm font-bold text-zinc-900 dark:text-zinc-100">{{ $action['label'] }}</span>
                            <span class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $action['hint'] }}</span>
                        </span>
                    </button>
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
