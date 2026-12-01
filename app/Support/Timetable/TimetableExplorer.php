<?php

namespace App\Support\Timetable;

use App\Models\TimetableClass;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Read-only lookups over the classes of one timetable version. A version
 * holds a few hundred classes, so they are loaded once and searched in
 * memory; matching is trimmed, case-insensitive and ignores repeated spaces.
 */
final class TimetableExplorer
{
    /**
     * @param  Collection<int, TimetableClass>  $classes  with `sections` loaded
     */
    public function __construct(private readonly Collection $classes) {}

    public static function normalize(?string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $text)));
    }

    /**
     * The individual teachers in a timetable teacher cell. Only commas that
     * are followed by a title (Mr., Ms., Dr. ...) separate two teachers, and
     * "Mr.Ali" is written as "Mr. Ali".
     *
     * @return list<string>
     */
    public static function splitTeachers(?string $cell): array
    {
        $parts = preg_split('/\s*,\s*(?=(?:mr|mrs|ms|miss|dr|prof|engr|sir|madam)\b)/i', (string) $cell) ?: [];

        return array_values(array_filter(array_map(
            fn (string $name): string => trim((string) preg_replace('/^((?:mr|mrs|ms|miss|dr|prof|engr)\.)(?=\S)/i', '$1 ', preg_replace('/\s+/u', ' ', $name))),
            $parts,
        ), fn (string $name): bool => $name !== ''));
    }

    /**
     * Section comparison key: lowercase with spaces, dashes and underscores
     * removed, so "7-B", "bsse 7b" and "BSSE-7B" line up.
     */
    public static function sectionKey(?string $text): string
    {
        return (string) preg_replace('/[\s\-_]+/u', '', mb_strtolower((string) $text));
    }

    /**
     * @return array{teachers: int, rooms: int, sections: int, subjects: int, classes: int}
     */
    public function stats(): array
    {
        return [
            'teachers' => $this->classes->flatMap(fn (TimetableClass $class): array => array_map(fn (string $n): string => self::normalize(trim($n)), explode(',', $class->teacher ?? '')))->filter()->unique()->count(),
            'rooms' => $this->classes->map(fn (TimetableClass $class): string => self::normalize($class->room))->filter()->unique()->count(),
            'sections' => $this->classes->flatMap(fn (TimetableClass $class) => $class->sections->pluck('section'))->unique()->count(),
            'subjects' => $this->classes->map(fn (TimetableClass $class): string => self::normalize($class->baseCourseName()))->filter()->unique()->count(),
            'classes' => $this->classes->count(),
        ];
    }

    /**
     * Full list for one tile: teachers, rooms, sections or subjects, each with
     * classes per week (teachers also hours and subjects).
     *
     * @return Collection<int, array{name: string, total: int, hours: float, subjects: string}>
     */
    public function directory(string $kind): Collection
    {
        $groups = match ($kind) {
            'teachers' => $this->classes->filter(fn (TimetableClass $class): bool => self::normalize($class->teacher) !== '')
                ->flatMap(fn (TimetableClass $class): array => array_map(
                    fn (string $name): array => ['key' => self::normalize(trim($name)), 'class' => $class, 'display' => trim($name)],
                    explode(',', $class->teacher ?? ''),
                ))
                ->filter(fn (array $row): bool => $row['key'] !== '')
                ->groupBy('key')
                ->map(fn (Collection $rows): Collection => $rows->pluck('class')->unique('id')),
            'rooms' => $this->classes->filter(fn (TimetableClass $class): bool => self::normalize($class->room) !== '')
                ->groupBy(fn (TimetableClass $class): string => self::normalize($class->room)),
            'subjects' => $this->classes->filter(fn (TimetableClass $class): bool => self::normalize($class->baseCourseName()) !== '')
                ->groupBy(fn (TimetableClass $class): string => self::normalize($class->baseCourseName())),
            default => $this->classes
                ->flatMap(fn (TimetableClass $class) => $class->sections->map(fn ($section): array => ['section' => $section->section, 'class' => $class]))
                ->groupBy('section')
                ->map(fn (Collection $rows): Collection => $rows->pluck('class')),
        };

        return $groups->sortKeys()->map(function (Collection $groupClasses, string $key) use ($kind): array {
            $first = $groupClasses->first();
            $minutes = $groupClasses->sum(fn (TimetableClass $class): int => (int) abs(Carbon::createFromFormat('H:i', self::hm($class->ends_at))->diffInMinutes(Carbon::createFromFormat('H:i', self::hm($class->starts_at)))));

            $displayName = match ($kind) {
                'teachers' => self::tidy(collect(explode(',', $first->teacher ?? ''))
                    ->map(fn (string $n): string => trim($n))
                    ->first(fn (string $n): bool => self::normalize($n) === $key) ?? $key),
                'rooms' => self::tidy($first->room),
                'subjects' => $first->baseCourseName(),
                default => $key,
            };

            return [
                'name' => $displayName,
                'total' => $groupClasses->count(),
                'hours' => round($minutes / 60, 1),
                'subjects' => $groupClasses->map(fn (TimetableClass $class): string => $class->baseCourseName())->unique()->sort()->implode(', '),
            ];
        })->values();
    }

    /**
     * Every class of one day, in time order.
     *
     * @return Collection<int, TimetableClass>
     */
    public function dayClasses(int $day): Collection
    {
        return $this->sorted($this->onDay($day));
    }

    /**
     * The next classes from now on, looking up to a week ahead. A class
     * that is running right now still counts. Limited to one section when
     * given, otherwise across the whole department.
     *
     * @return Collection<int, array{class: TimetableClass, daysAhead: int}>
     */
    public function upcoming(CarbonInterface $now, int $limit = 3, ?string $section = null): Collection
    {
        $pool = $section === null
            ? $this->classes
            : ($this->sections($section, null, true)->first()['classes'] ?? new Collection);

        $upcoming = new Collection;

        for ($daysAhead = 0; $daysAhead < 7 && $upcoming->count() < $limit; $daysAhead++) {
            $day = $now->copy()->addDays($daysAhead)->dayOfWeekIso;

            foreach ($this->sorted($pool->where('day', $day)) as $class) {
                if ($daysAhead === 0 && self::hm($class->ends_at) <= $now->format('H:i')) {
                    continue;
                }

                $upcoming->push(['class' => $class, 'daysAhead' => $daysAhead]);
            }
        }

        return $upcoming->take($limit)->values();
    }

    /**
     * The teachers with the most classes a week.
     *
     * @return Collection<int, array{name: string, total: int, hours: float, subjects: string}>
     */
    public function busiestTeachers(int $limit = 3): Collection
    {
        return $this->directory('teachers')->sortByDesc('total')->take($limit)->values();
    }

    /**
     * Every class of the timetable in day and time order.
     *
     * @return Collection<int, TimetableClass>
     */
    public function allClasses(): Collection
    {
        return $this->sorted($this->classes);
    }

    /**
     * Days that have at least one class anywhere in the timetable.
     *
     * @return list<int>
     */
    public function days(): array
    {
        return array_values($this->classes->pluck('day')->unique()->sort()->all());
    }

    /**
     * Per matching teacher: the week by day plus the workload summary.
     *
     * @return Collection<int, array{name: string, byDay: Collection<array-key, Collection<int, TimetableClass>>, perDay: array<int>, teachingDays: int, freeDays: list<int>, total: int}>
     */
    public function teachers(string $term, ?int $day, bool $exact = false): Collection
    {
        $needle = self::normalize($term);
        $allDays = $this->days();

        $matching = $this->classes
            ->filter(fn (TimetableClass $class): bool => $class->teacher !== null && self::matches(self::normalize($class->teacher), $needle, $exact));

        $individuals = $matching
            ->flatMap(fn (TimetableClass $class): array => array_map(fn (string $name): string => self::normalize(trim($name)), explode(',', $class->teacher ?? '')))
            ->filter(fn (string $name): bool => $name !== '' && self::matches($name, $needle, $exact))
            ->unique()
            ->sort()
            ->values();

        return $individuals->map(function (string $key) use ($matching, $day, $allDays): array {
            $classes = $matching->filter(fn (TimetableClass $class): bool => collect(explode(',', $class->teacher ?? ''))
                ->contains(fn (string $name): bool => self::normalize(trim($name)) === $key));

            $week = $this->sorted($classes);
            $byDay = $week->groupBy('day');
            $perDay = $byDay->map->count()->all();

            $displayName = $classes
                ->map(fn (TimetableClass $class): ?string => collect(explode(',', $class->teacher ?? ''))
                    ->map(fn (string $n): string => trim($n))
                    ->first(fn (string $n): bool => self::normalize($n) === $key))
                ->filter()
                ->first() ?? $key;

            return [
                'name' => self::tidy($displayName),
                'byDay' => $day === null ? $byDay : $byDay->filter(fn ($rows, $key): bool => (int) $key === $day),
                'perDay' => $perDay,
                'teachingDays' => count($perDay),
                'freeDays' => array_values(array_diff($allDays, array_keys($perDay))),
                'total' => $week->count(),
            ];
        });
    }

    /**
     * Per matching subject (theory and lab together): who teaches it, when, where.
     *
     * @return Collection<int, array{name: string, classes: Collection<int, TimetableClass>}>
     */
    public function subjects(string $term, ?int $day, bool $exact = false): Collection
    {
        $needle = self::normalize($term);

        return $this->sorted($this->onDay($day)->filter(fn (TimetableClass $class): bool => self::matches(self::normalize($exact ? $class->baseCourseName() : $class->course), $needle, $exact)))
            ->groupBy(fn (TimetableClass $class): string => self::normalize($class->baseCourseName()))
            ->sortKeys()
            ->map(fn (Collection $subjectClasses): array => ['name' => $subjectClasses->first()->baseCourseName(), 'classes' => $subjectClasses])
            ->values();
    }

    /**
     * Per matching room: booked classes and free slots for each day.
     *
     * @return Collection<int, array{name: string, days: array<int, array{booked: Collection<int, TimetableClass>, free: list<string>}>}>
     */
    public function rooms(string $term, ?int $day, bool $exact = false): Collection
    {
        $needle = self::normalize($term);
        $days = $day === null ? $this->days() : [$day];

        return $this->classes
            ->filter(fn (TimetableClass $class): bool => self::matches(self::normalize($class->room), $needle, $exact))
            ->groupBy(fn (TimetableClass $class): string => self::normalize($class->room))
            ->sortKeys()
            ->map(function (Collection $roomClasses) use ($days): array {
                $perDay = [];

                foreach ($days as $dayNumber) {
                    $slots = $this->atomicSlots($dayNumber);
                    $booked = $this->sorted($roomClasses->where('day', $dayNumber));
                    $free = array_values(array_filter($slots, fn (array $slot): bool => $booked->doesntContain(fn (TimetableClass $class): bool => $slot[0] < self::hm($class->ends_at) && self::hm($class->starts_at) < $slot[1])));
                    $perDay[$dayNumber] = ['booked' => $booked, 'free' => array_map(fn (array $slot): string => self::twelveHour($slot[0]).' – '.self::twelveHour($slot[1]), $free)];
                }

                return ['name' => self::tidy($roomClasses->first()->room), 'days' => $perDay];
            })
            ->values();
    }

    /**
     * Per matching section: its full weekly timetable.
     *
     * @return Collection<int, array{name: string, classes: Collection<int, TimetableClass>}>
     */
    public function sections(string $term, ?int $day, bool $exact = false): Collection
    {
        $needle = self::sectionKey($term);

        return $this->classes
            ->flatMap(fn (TimetableClass $class) => $class->sections->pluck('section'))
            ->unique()
            ->filter(fn (string $section): bool => $exact ? self::sectionKey($section) === $needle : str_contains(self::sectionKey($section), $needle))
            ->sort()
            ->values()
            ->map(fn (string $name): array => [
                'name' => $name,
                'classes' => $this->sorted($this->onDay($day)->filter(fn (TimetableClass $class): bool => $class->sections->contains('section', $name))),
            ]);
    }

    /**
     * Every room that has a class, A to Z.
     *
     * @return list<string>
     */
    public function roomNames(): array
    {
        $names = $this->classes
            ->filter(fn (TimetableClass $class): bool => self::normalize($class->room) !== '')
            ->groupBy(fn (TimetableClass $class): string => self::normalize($class->room))
            ->sortKeys()
            ->map(fn (Collection $roomClasses): string => self::tidy($roomClasses->first()->room))
            ->all();

        return array_values($names);
    }

    /**
     * Rooms with their floor, weekly class count and, per day, what is
     * booked and which slots are free. One room when `$room` is given.
     *
     * @return Collection<int, array{name: string, floor: string|null, totalClasses: int, days: array<int, array{booked: Collection<int, TimetableClass>, free: list<string>}>}>
     */
    public function roomAvailability(?string $room, ?int $day): Collection
    {
        $byRoom = $this->classes->groupBy(fn (TimetableClass $class): string => self::normalize($class->room));

        return $this->rooms($room ?? '', $day, $room !== null && $room !== '')
            ->map(function (array $entry) use ($byRoom): array {
                $roomClasses = $byRoom->get(self::normalize($entry['name']), new Collection);
                $floor = $roomClasses->pluck('floor')->filter()->first();

                return [
                    'name' => $entry['name'],
                    'floor' => is_string($floor) ? $floor : null,
                    'totalClasses' => $roomClasses->count(),
                    'days' => $entry['days'],
                ];
            });
    }

    /**
     * For each day's time slot, the rooms that are free and the ones
     * taken. Limited to one day and/or one slot ("08:00-09:20") when given.
     *
     * @return Collection<int, array{day: int, slot: string, label: string, start: string, end: string, freeRooms: list<string>, occupiedRooms: list<string>, totalRooms: int, freeCount: int}>
     */
    public function freeRooms(?int $day, ?string $time = null): Collection
    {
        $rooms = $this->roomNames();
        $results = new Collection;

        foreach ($day === null ? $this->days() : [$day] as $dayNumber) {
            $dayClasses = $this->onDay($dayNumber);

            foreach ($this->atomicSlots($dayNumber) as [$start, $end]) {
                if ($time !== null && $time !== '' && $time !== $start.'-'.$end) {
                    continue;
                }

                $busy = $dayClasses
                    ->filter(fn (TimetableClass $class): bool => $start < self::hm($class->ends_at) && self::hm($class->starts_at) < $end)
                    ->map(fn (TimetableClass $class): string => self::normalize($class->room))
                    ->unique()
                    ->all();

                $free = array_values(array_filter($rooms, fn (string $name): bool => ! in_array(self::normalize($name), $busy, true)));
                $occupied = array_values(array_filter($rooms, fn (string $name): bool => in_array(self::normalize($name), $busy, true)));

                $results->push([
                    'day' => $dayNumber,
                    'slot' => $start.' - '.$end,
                    'label' => self::twelveHour($start).' – '.self::twelveHour($end),
                    'start' => $start,
                    'end' => $end,
                    'freeRooms' => $free,
                    'occupiedRooms' => $occupied,
                    'totalRooms' => count($rooms),
                    'freeCount' => count($free),
                ]);
            }
        }

        return $results;
    }

    /**
     * Every slot of any day, for a picker: value "08:00-09:20" and a
     * 12-hour label, by start time.
     *
     * @return list<array{value: string, label: string}>
     */
    public function slotOptions(): array
    {
        $options = collect($this->days())
            ->flatMap(fn (int $day): array => $this->atomicSlots($day))
            ->unique(fn (array $slot): string => $slot[0].$slot[1])
            ->sortBy(fn (array $slot): string => $slot[0].$slot[1])
            ->map(fn (array $slot): array => ['value' => $slot[0].'-'.$slot[1], 'label' => self::twelveHour($slot[0]).' – '.self::twelveHour($slot[1])])
            ->all();

        return array_values($options);
    }

    /**
     * The distinct time slots of one day (all days when none is given) as
     * [start, end] pairs, leaving out merged slots that span shorter ones.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function atomicSlots(?int $day = null): array
    {
        $slots = $this->onDay($day)
            ->map(fn (TimetableClass $class): array => [self::hm($class->starts_at), self::hm($class->ends_at)])
            ->unique(fn (array $slot): string => $slot[0].$slot[1])
            ->sortBy(fn (array $slot): string => $slot[0].$slot[1])
            ->values();

        return array_values($slots
            ->reject(fn (array $slot): bool => $slots->contains(fn (array $other): bool => $other !== $slot && $other[0] >= $slot[0] && $other[1] <= $slot[1]))
            ->values()
            ->all());
    }

    /**
     * @return Collection<int, TimetableClass>
     */
    private function onDay(?int $day): Collection
    {
        return $day === null ? $this->classes : $this->classes->where('day', $day);
    }

    /**
     * @param  Collection<int, TimetableClass>  $classes
     * @return Collection<int, TimetableClass>
     */
    private function sorted(Collection $classes): Collection
    {
        return $classes->sortBy(fn (TimetableClass $class): string => $class->day.$class->starts_at.$class->room)->values();
    }

    private static function matches(string $value, string $needle, bool $exact): bool
    {
        return $exact ? $value === $needle : str_contains($value, $needle);
    }

    private static function hm(string $time): string
    {
        return substr($time, 0, 5);
    }

    private static function twelveHour(string $time): string
    {
        return Carbon::createFromFormat('H:i', $time)->format('g:i A');
    }

    private static function tidy(?string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $text));
    }
}
