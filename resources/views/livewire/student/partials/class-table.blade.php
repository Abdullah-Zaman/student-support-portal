@php
    $dayBadges = [
        1 => 'bg-blue-50 text-blue-700 ring-blue-600/20',
        2 => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        3 => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        4 => 'bg-pink-50 text-pink-700 ring-pink-600/20',
        5 => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
        6 => 'bg-teal-50 text-teal-700 ring-teal-600/20',
    ];
@endphp

<div class="overflow-x-auto">
    <table class="w-full min-w-[640px] border-collapse text-sm">
        <thead>
            <tr class="bg-zinc-50 text-left text-xs font-semibold tracking-wide text-zinc-500 uppercase dark:bg-zinc-800 dark:text-zinc-400">
                <th class="px-5 py-2.5">{{ __('Day') }}</th>
                <th class="px-3 py-2.5">{{ __('Time Slot') }}</th>
                <th class="px-3 py-2.5">{{ __('Room') }}</th>
                <th class="px-3 py-2.5">{{ __('Subject / Course') }}</th>
                <th class="px-5 py-2.5">{{ $lastColumn === 'teacher' ? __('Instructor') : __('Section(s)') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($classes as $class)
                <tr class="border-t border-zinc-200 dark:border-zinc-700" wire:key="class-row-{{ $class->id }}-{{ $lastColumn }}">
                    <td class="px-5 py-3 whitespace-nowrap">
                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $dayBadges[$class->day] ?? 'bg-zinc-100 text-zinc-700 ring-zinc-500/20' }}">{{ __($class->dayName()) }}</span>
                    </td>
                    <td class="px-3 py-3 whitespace-nowrap text-zinc-900 tabular-nums dark:text-zinc-100">{{ $class->timeLabel() }}</td>
                    <td class="px-3 py-3 text-zinc-700 dark:text-zinc-300">{{ $class->room ?: '—' }}</td>
                    <td class="px-3 py-3">
                        <span class="block font-semibold text-zinc-900 dark:text-zinc-100">{{ $class->baseCourseName() }}</span>
                        @if ($class->type)
                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $class->type->label() }}</span>
                        @endif
                    </td>
                    <td class="px-5 py-3 text-zinc-700 dark:text-zinc-300">
                        @if ($lastColumn === 'teacher')
                            {{ $class->teacher ?: '—' }}
                        @else
                            {{ $class->sections->pluck('section')->implode(', ') ?: '—' }}
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
