<div class="flex flex-col gap-6 py-7">
    <x-page-header :title="__('Counseling Hours')" :subtitle="__('Manage faculty counseling and office hours for students.')">
        <x-slot:actions>
            @can('create', App\Models\CounselingSchedule::class)
                <flux:button variant="primary" icon="plus" wire:click="startCreate" data-test="add-counseling">{{ __('Add counseling hours') }}</flux:button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="flex flex-wrap items-end gap-4">
        <div class="min-w-0 flex-1 basis-64">
            <flux:input wire:model.live.debounce.300ms="search" :placeholder="__('Search by teacher name')" icon="magnifying-glass" data-test="counseling-search" />
        </div>
    </div>

    @if ($this->schedules->isEmpty())
        <x-empty-state icon="clock" :title="__('No counseling hours yet')" :description="$search !== '' ? __('No counseling hours match this search.') : __('Add counseling hours for teachers so students can see when faculty is available.')" />
    @else
        @php
            $grouped = $this->schedules->groupBy('teacher_name');
        @endphp

        @foreach ($grouped as $teacherName => $teacherSchedules)
            <x-panel :title="$teacherName" wire:key="teacher-{{ md5($teacherName) }}">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[560px] border-collapse text-sm">
                        <thead>
                            <tr class="text-left text-xs font-semibold tracking-[0.06em] text-subtle uppercase">
                                <th class="px-[22px] py-2">{{ __('Day') }}</th>
                                <th class="px-3 py-2">{{ __('Time') }}</th>
                                <th class="px-3 py-2">{{ __('Location') }}</th>
                                <th class="px-[22px] py-2"><span class="sr-only">{{ __('Actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($teacherSchedules as $schedule)
                                <tr class="border-t border-border-soft" wire:key="schedule-{{ $schedule->id }}">
                                    <td class="px-[22px] py-2.5 font-semibold text-ink">{{ __($schedule->dayName()) }}</td>
                                    <td class="px-3 py-2.5 text-ink-soft tabular-nums">{{ $schedule->timeLabel() }}</td>
                                    <td class="px-3 py-2.5 text-ink-soft">{{ $schedule->location ?? '—' }}</td>
                                    <td class="px-[22px] py-2.5 text-right">
                                        <div class="flex justify-end gap-1">
                                            <flux:button variant="ghost" size="sm" icon="pencil-square" wire:click="startEdit({{ $schedule->id }})" data-test="edit-counseling-{{ $schedule->id }}">{{ __('Edit') }}</flux:button>
                                            <flux:button variant="ghost" size="sm" icon="trash" wire:click="confirmDelete({{ $schedule->id }})" data-test="delete-counseling-{{ $schedule->id }}">{{ __('Delete') }}</flux:button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-panel>
        @endforeach
    @endif

    <flux:modal name="counseling-form" class="md:w-[32rem]">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingId ? __('Edit counseling hours') : __('Add counseling hours') }}</flux:heading>
                <flux:subheading>{{ __('Set the day, time and location for a teacher\'s office hours.') }}</flux:subheading>
            </div>

            <div class="flex flex-col gap-4">
                <div>
                    <flux:label>{{ __('Teacher') }}</flux:label>
                    <flux:select wire:model="teacher_name" data-test="counseling-teacher">
                        <flux:select.option value="">{{ __('Select a teacher') }}</flux:select.option>
                        @foreach ($this->teacherNames as $name)
                            <flux:select.option :value="$name">{{ $name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:description>{{ __('Teachers from the published timetable. Type a custom name if needed.') }}</flux:description>
                    @error('teacher_name')
                        <p class="m-0 mt-1 text-sm text-red-600" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                @if ($editingId)
                    <div>
                        <flux:select wire:model="days.0" :label="__('Day')">
                            @foreach (\App\Models\TimetableClass::DAY_NAMES as $dayNumber => $dayName)
                                <flux:select.option :value="(string) $dayNumber">{{ __($dayName) }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        @error('days.0')
                            <p class="m-0 mt-1 text-sm text-red-600" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                @else
                    <div>
                        <flux:label>{{ __('Days') }}</flux:label>
                        <flux:checkbox.group wire:model="days">
                            @foreach (\App\Models\TimetableClass::DAY_NAMES as $dayNumber => $dayName)
                                <flux:checkbox :value="(string) $dayNumber" :label="__($dayName)" />
                            @endforeach
                        </flux:checkbox.group>
                        @error('days')
                            <p class="m-0 mt-1 text-sm text-red-600" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                <div class="grid grid-cols-2 gap-4">
                    <flux:input type="time" wire:model="starts_at" :label="__('Start time')" data-test="counseling-start" />
                    <flux:input type="time" wire:model="ends_at" :label="__('End time')" data-test="counseling-end" />
                </div>
                @error('starts_at')
                    <p class="m-0 text-sm text-red-600" role="alert">{{ $message }}</p>
                @enderror
                @error('ends_at')
                    <p class="m-0 text-sm text-red-600" role="alert">{{ $message }}</p>
                @enderror

                <flux:input wire:model="location" :label="__('Location (optional)')" maxlength="100" :placeholder="__('e.g. Room 203, 2nd Floor')" data-test="counseling-location" />
            </div>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" wire:click="save" data-test="counseling-save">{{ $editingId ? __('Update') : __('Save') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="confirm-delete-counseling" class="md:w-[24rem]">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete counseling hours?') }}</flux:heading>
                <flux:subheading>{{ __('This cannot be undone.') }}</flux:subheading>
            </div>
            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="delete" data-test="counseling-delete-confirm">{{ __('Delete') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
