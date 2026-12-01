<div class="flex flex-col gap-6">
    @if ($this->stats === null)
        <x-empty-state icon="magnifying-glass" :title="__('No published timetable')" :description="__('Publish a timetable version (for Super Admin: choose a department) to see its statistics and search it.')" />
    @else
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-5" data-test="timetable-stats">
            @foreach ([['teachers', __('Teachers')], ['rooms', __('Rooms and labs')], ['sections', __('Sections')], ['subjects', __('Subjects')], ['classes', __('Classes per week')]] as [$kind, $label])
                <button type="button" wire:click="openListing('{{ $kind }}')" aria-pressed="{{ $listing === $kind ? 'true' : 'false' }}" class="cursor-pointer border-0 bg-transparent p-0 text-left" data-test="open-{{ $kind }}">
                    <x-stat-tile :label="$label" :value="$this->stats[$kind]" class="h-full transition hover:shadow-md" data-test="stat-{{ $kind }}" />
                </button>
            @endforeach
        </div>

        @if ($this->listingRows !== null)
            <x-panel :title="__('All :list', ['list' => $listing === 'classes' ? __('classes') : __($listing)])" data-test="timetable-listing">
                @if ($listing === 'classes')
                    @foreach ($this->listingRows->groupBy('day') as $dayNumber => $dayClasses)
                        @include('livewire.admin.timetables.partials.class-rows', ['title' => __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]), 'classes' => $dayClasses, 'columns' => ['time', 'course', 'teacher', 'sections', 'room']])
                    @endforeach
                @else
                    @php
                        $itemMode = ['teachers' => 'teacher', 'rooms' => 'room', 'sections' => 'section', 'subjects' => 'subject'][$listing];
                    @endphp
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[480px] border-collapse text-sm">
                            <thead>
                                <tr class="text-left text-xs font-semibold tracking-[0.06em] text-subtle uppercase">
                                    <th class="px-3 py-2 first:pl-[22px]">{{ __('Name') }}</th>
                                    <th class="px-3 py-2">{{ __('Classes per week') }}</th>
                                    @if ($listing === 'teachers')
                                        <th class="px-3 py-2">{{ __('Hours') }}</th>
                                        <th class="px-3 py-2 last:pr-[22px]">{{ __('Subjects') }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->listingRows as $row)
                                    <tr class="border-t border-border-soft" wire:key="row-{{ $listing }}-{{ $loop->index }}">
                                        <td class="px-3 py-2.5 first:pl-[22px]">
                                            <button type="button" wire:click="openItem('{{ $itemMode }}', @js($row['name']))" class="cursor-pointer border-0 bg-transparent p-0 text-left text-sm text-plum underline">{{ $row['name'] }}</button>
                                        </td>
                                        <td class="px-3 py-2.5 tabular-nums text-ink-soft">{{ $row['total'] }}</td>
                                        @if ($listing === 'teachers')
                                            <td class="px-3 py-2.5 tabular-nums text-ink-soft">{{ $row['hours'] }}</td>
                                            <td class="px-3 py-2.5 text-ink-soft last:pr-[22px]">{{ $row['subjects'] }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-panel>
        @endif

        <x-panel :title="__('Search the timetable')">
            <div class="flex flex-col gap-4 p-[22px]">
                <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('Search by') }}">
                    @foreach (['teacher' => __('Teacher'), 'subject' => __('Subject'), 'room' => __('Room'), 'section' => __('Section'), 'student' => __('Student (Reg. No.)')] as $key => $label)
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
                        <flux:input wire:model.live.debounce.300ms="term" :label="__('Search')" :placeholder="$mode === 'student' ? __('Search by name or reg no, e.g. F22-171') : __('Type to search')" icon="magnifying-glass" maxlength="100" data-test="timetable-search" />
                        @if ($mode === 'student')
                        @endif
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
        @elseif ($results['notFound'])
            <x-empty-state icon="user" :title="__('Student not found')" :description="__('No student matching this name or registration number was found in your department.')" data-test="student-not-found" />
        @elseif ($results['candidates']->isNotEmpty())
            <x-panel :title="__('Matching students')">
                <ul class="m-0 list-none divide-y divide-border-soft p-0" data-test="student-candidates">
                    @foreach ($results['candidates'] as $candidate)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-[22px] py-3 text-sm">
                            <span class="font-semibold text-ink">{{ $candidate['name'] }} <span class="font-normal text-muted">· {{ $candidate['program'] ?? '—' }}</span></span>
                            <button type="button" wire:click="$set('term', '{{ $candidate['registration_no'] }}')" class="cursor-pointer border-0 bg-transparent p-0 text-sm text-plum underline">{{ $candidate['registration_no'] }}</button>
                        </li>
                    @endforeach
                </ul>
            </x-panel>
        @else
            @if ($results['student'])
                <x-card data-test="student-summary">
                    <p class="m-0 text-base font-bold text-ink">{{ $results['student']['name'] }}</p>
                    <p class="m-0 text-sm text-muted">{{ $results['student']['registration_no'] }} · {{ __('Semester') }} {{ $results['student']['semester'] }}@if ($results['student']['section']) · {{ $results['student']['section'] }}@endif</p>
                </x-card>
                @if ($results['student']['section'] === null)
                    <x-empty-state icon="calendar-days" :title="__('No section selected')" :description="__('This student has not selected a section in their profile yet, so there is no timetable to show.')" data-test="student-no-section" />
                @endif
            @endif

            @if ($results['items']->isEmpty() && ($results['student'] === null || $results['student']['section'] !== null))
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
                            <span>{{ __('Per day') }}: <strong>{{ collect($item['perDay'])->map(fn ($count, $d) => __(\App\Models\TimetableClass::DAY_NAMES[$d]).' '.$count)->implode(' · ') }}</strong></span>
                        </div>
                        @foreach ($item['byDay'] as $dayNumber => $dayClasses)
                            @include('livewire.admin.timetables.partials.class-rows', ['title' => __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]), 'classes' => $dayClasses, 'columns' => ['time', 'course', 'coteachers', 'sections', 'room'], 'self' => $item['name']])
                        @endforeach
                    @elseif ($mode === 'room')
                        @foreach ($item['days'] as $dayNumber => $dayData)
                            @include('livewire.admin.timetables.partials.class-rows', ['title' => __(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]), 'classes' => $dayData['booked'], 'columns' => ['time', 'course', 'teacher', 'sections'], 'free' => $dayData['free']])
                        @endforeach
                    @elseif ($mode === 'subject')
                        @php
                            $subjectDays = $item['classes']->groupBy('day');
                        @endphp
                        @foreach ($subjectDays as $dayNumber => $dayClasses)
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
