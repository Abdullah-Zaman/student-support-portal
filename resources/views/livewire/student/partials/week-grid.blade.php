@php
    $palette = [
        'border-emerald-500 bg-emerald-50 text-emerald-900',
        'border-indigo-500 bg-indigo-50 text-indigo-900',
        'border-orange-500 bg-orange-50 text-orange-900',
        'border-blue-500 bg-blue-50 text-blue-900',
        'border-pink-500 bg-pink-50 text-pink-900',
        'border-teal-500 bg-teal-50 text-teal-900',
    ];

    $startHours = $classes->map(fn ($class) => (int) substr($class->starts_at, 0, 2));
    $firstHour = min(8, $startHours->min() ?? 8);
    $lastHour = max(16, $startHours->max() ?? 16);
    $cells = $classes->groupBy(fn ($class) => $class->day.'-'.(int) substr($class->starts_at, 0, 2));

    $now = now();
    $columnDates = collect($dayNumbers)->mapWithKeys(fn ($dayNumber) => [$dayNumber => $weekStart->addDays($dayNumber - 1)]);
    $todayColumn = $columnDates->search(fn ($date) => $date->isSameDay($now));
    $showNowLine = $todayColumn !== false && $now->hour >= $firstHour && $now->hour <= $lastHour;
@endphp

<div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white shadow-sm" data-test="week-grid" wire:poll.60s.visible>
    <table class="w-full table-fixed border-collapse text-sm {{ count($dayNumbers) > 1 ? 'min-w-[960px]' : 'min-w-[360px]' }}">
        <thead>
            <tr class="border-b border-zinc-200 bg-zinc-50">
                <th class="w-20 px-3 py-3 text-left text-xs font-semibold tracking-wide text-zinc-500 uppercase">{{ __('Time') }}</th>
                @foreach ($dayNumbers as $dayNumber)
                    @php
                        $isToday = $todayColumn === $dayNumber;
                    @endphp
                    <th class="border-l border-zinc-200 px-3 py-3 text-left" @if ($isToday) aria-current="date" @endif>
                        <span class="block text-xs font-semibold tracking-wide uppercase {{ $isToday ? 'text-indigo-600' : 'text-zinc-500' }}">{{ mb_substr(__(\App\Models\TimetableClass::DAY_NAMES[$dayNumber]), 0, 3) }}</span>
                        <span class="block text-[11px] font-normal {{ $isToday ? 'text-indigo-500' : 'text-zinc-400' }}">{{ $columnDates[$dayNumber]->format('j M') }}</span>
                        @if ($isToday)
                            <span class="mt-1 block h-0.5 w-6 rounded-full bg-indigo-600" aria-hidden="true"></span>
                        @endif
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @for ($hour = $firstHour; $hour <= $lastHour; $hour++)
                <tr class="border-t border-zinc-100">
                    <th scope="row" class="px-3 py-2 text-left align-top text-xs font-medium whitespace-nowrap text-zinc-500 tabular-nums">{{ \Illuminate\Support\Carbon::createFromTime($hour)->format('g:i A') }}</th>
                    @foreach ($dayNumbers as $dayNumber)
                        <td class="relative h-[76px] border-l border-zinc-100 p-1 align-top {{ $todayColumn === $dayNumber ? 'bg-indigo-50/30' : '' }}">
                            @foreach ($cells->get($dayNumber.'-'.$hour, collect()) as $class)
                                <div
                                    class="mb-1 overflow-hidden rounded-md border-l-[3px] px-2 py-1.5 text-xs {{ $palette[$class->paletteIndex(count($palette))] }}"
                                    title="{{ $class->course }} &middot; {{ $class->timeLabel() }} &middot; {{ $class->teacher ?? '—' }} &middot; {{ $class->sections->pluck('section')->implode(', ') }}"
                                    wire:key="grid-class-{{ $class->id }}"
                                >
                                    <div class="truncate font-bold">{{ $class->baseCourseName() }}</div>
                                    <div class="truncate text-[11px] text-zinc-500">{{ $class->type?->label() }}{{ $class->type !== null && $class->room ? ' · ' : '' }}{{ $class->room }}</div>
                                    @if ($class->teacher)
                                        <div class="truncate text-[11px] text-zinc-600">{{ $class->teacher }}</div>
                                    @endif
                                    @if ($class->sections->isNotEmpty())
                                        <div class="truncate text-[11px] font-medium text-zinc-500">{{ $class->sections->pluck('section')->implode(', ') }}</div>
                                    @endif
                                </div>
                            @endforeach

                            @if ($showNowLine && $todayColumn === $dayNumber && $hour === $now->hour)
                                <div class="pointer-events-none absolute inset-x-0 z-10 flex items-center" style="top: {{ round($now->minute / 60 * 100) }}%" data-test="now-line" aria-hidden="true">
                                    <span class="-ml-1 size-2 shrink-0 rounded-full bg-red-500"></span>
                                    <span class="h-px flex-1 bg-red-500"></span>
                                </div>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endfor
        </tbody>
    </table>
</div>
