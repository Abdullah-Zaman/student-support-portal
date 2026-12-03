<?php

namespace App\Livewire\Student;

use App\Enums\RoleName;
use App\Enums\TimetableVersionStatus;
use App\Models\Department;
use App\Models\TimetableClass;
use App\Models\TimetableVersion;
use App\Support\Timetable\TimetableExplorer as Explorer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Department Timetable')]
class TimetableExplorer extends Component
{
    public const MODES = ['teacher', 'subject', 'room', 'section'];

    public const DISPLAYS = ['hub', 'teacher', 'section', 'rooms', 'free-slots'];

    public const RESULT_LIMIT = 10;

    public string $mode = 'teacher';

    public string $term = '';

    public string $day = '';

    public string $display = 'hub';

    public string $selectedSection = '';

    public string $selectedRoom = '';

    public string $selectedTime = '';

    public function mount(): void
    {
        $this->authorize('exploreDepartment', TimetableVersion::class);
    }

    /**
     * The user's own department. Someone without one (Super Admin, Dean)
     * sees the latest published timetable, within their faculty if they
     * have one.
     */
    protected function departmentId(): ?int
    {
        $user = Auth::user();

        if ($user->department_id !== null) {
            return $user->department_id;
        }

        $departmentId = TimetableVersion::query()
            ->where('status', TimetableVersionStatus::Published)
            ->when($user->faculty_id !== null, fn ($query) => $query->whereIn('department_id', Department::query()->where('faculty_id', $user->faculty_id)->select('id')))
            ->latest('published_at')
            ->value('department_id');

        return $departmentId === null ? null : (int) $departmentId;
    }

    /**
     * Rooms, subjects and sections are searched in the hub, so choosing
     * one of those modes brings the hub forward.
     */
    public function updatedMode(): void
    {
        if (! in_array($this->mode, self::MODES, true)) {
            $this->mode = 'teacher';
        }

        if ($this->mode !== 'teacher') {
            $this->display = 'hub';
        }
    }

    public function updatedTerm(): void
    {
        $this->term = Str::limit(trim($this->term), 100, '');

        if ($this->display === 'teacher') {
            $this->mode = 'teacher';
        }
    }

    public function updatedDay(): void
    {
        if (! in_array((int) $this->day, range(1, 7), true)) {
            $this->day = '';
        }
    }

    public function updatedSelectedRoom(): void
    {
        $this->selectedRoom = Str::limit(trim($this->selectedRoom), 100, '');
    }

    public function updatedSelectedTime(): void
    {
        if (! $this->isTimeSlot($this->selectedTime)) {
            $this->selectedTime = '';
        }
    }

    public function selectRoom(string $name): void
    {
        $this->selectedRoom = Str::limit(trim($name), 100, '');
        $this->display = 'rooms';
    }

    public function clearRoom(): void
    {
        $this->selectedRoom = '';
    }

    public function selectTimeSlot(string $slot): void
    {
        $this->selectedTime = $this->isTimeSlot($slot) ? $slot : '';
        $this->display = 'free-slots';
    }

    public function clearTimeSlot(): void
    {
        $this->selectedTime = '';
    }

    private function isTimeSlot(string $value): bool
    {
        return $value === '' || preg_match('/^\d{2}:\d{2}-\d{2}:\d{2}$/', $value) === 1;
    }

    public function updatedDisplay(): void
    {
        $this->day = '';
        $this->selectedRoom = '';
        $this->selectedTime = '';

        if (! in_array($this->display, self::DISPLAYS, true)) {
            $this->display = 'hub';
        }

        if ($this->display === 'teacher') {
            $this->mode = 'teacher';
        }
    }

    public function searchTeacher(string $name): void
    {
        $this->mode = 'teacher';
        $this->term = Str::limit(trim($name), 100, '');
        $this->display = 'teacher';
    }

    /**
     * Opens the section view on the signed-in student's own section; anyone
     * without one lands on the section view to pick a section themselves.
     */
    public function myTimetable(): void
    {
        $section = Auth::user()->student?->section;

        if ($section !== null && $section !== '') {
            $this->selectedSection = $section;
        }

        $this->display = 'section';
    }

    public function selectSection(string $name): void
    {
        $this->selectedSection = Str::limit(trim($name), 50, '');
        $this->display = 'section';
    }

    #[Computed]
    public function version(): ?TimetableVersion
    {
        return TimetableVersion::publishedForDepartment($this->departmentId());
    }

    #[Computed]
    public function explorer(): ?Explorer
    {
        if ($this->version() === null) {
            return null;
        }

        /** @var Collection<int, TimetableClass> $classes */
        $classes = $this->version()->classes()->with('sections:id,timetable_class_id,section')->get();

        return new Explorer($classes);
    }

    /**
     * @return array{teachers: int, rooms: int, sections: int, subjects: int, classes: int}|null
     */
    #[Computed]
    public function stats(): ?array
    {
        return $this->explorer()?->stats();
    }

    /**
     * @return list<int>
     */
    #[Computed]
    public function days(): array
    {
        return $this->explorer()?->days() ?? [];
    }

    private function dayFilter(): ?int
    {
        $day = (int) $this->day;

        return in_array($day, $this->days(), true) ? $day : null;
    }

    /**
     * @return Collection<int, TimetableClass>
     */
    #[Computed]
    public function allClasses(): Collection
    {
        return $this->explorer()?->allClasses() ?? new Collection;
    }

    /**
     * Every match of the typed search, null while nothing is typed.
     *
     * @return Collection<int, mixed>|null
     */
    #[Computed]
    public function allMatches(): ?Collection
    {
        $term = Explorer::normalize($this->term);

        if ($this->explorer() === null || $term === '') {
            return null;
        }

        $day = $this->dayFilter();

        return match ($this->mode) {
            'subject' => $this->explorer()->subjects($term, $day),
            'room' => $this->explorer()->rooms($term, $day),
            'section' => $this->explorer()->sections($term, $day),
            default => $this->explorer()->teachers($term, $day),
        };
    }

    /**
     * @return array{items: Collection<int, mixed>, total: int}|null
     */
    #[Computed]
    public function results(): ?array
    {
        $matches = $this->allMatches();

        if ($matches === null) {
            return null;
        }

        return [
            'items' => $matches->take(self::RESULT_LIMIT),
            'total' => $matches->count(),
        ];
    }

    /**
     * One entry per individual teacher (a combined class counts for each
     * of its teachers), A to Z. A typed teacher search narrows the names
     * and a chosen day narrows the classes.
     *
     * @return Collection<int, array{name: string, initials: string, classes: Collection<int, TimetableClass>, activeDays: int, weeklyLectures: int}>
     */
    #[Computed]
    public function teacherSchedules(): Collection
    {
        $needle = $this->mode === 'teacher' ? Explorer::normalize($this->term) : '';
        $day = $this->dayFilter();

        return $this->allClasses()
            ->when($day !== null, fn (Collection $classes): Collection => $classes->where('day', $day))
            ->flatMap(fn (TimetableClass $class): array => array_map(
                fn (string $name): array => ['name' => $name, 'class' => $class],
                Explorer::splitTeachers($class->teacher),
            ))
            ->groupBy(fn (array $row): string => Explorer::normalize($row['name']))
            ->filter(fn (Collection $rows, string $key): bool => $needle === '' || str_contains($key, $needle))
            ->sortKeys()
            ->map(function (Collection $rows): array {
                $classes = $this->inScheduleOrder($rows->pluck('class')->unique('id'));

                return [
                    'name' => (string) $rows->first()['name'],
                    'initials' => $this->initials((string) $rows->first()['name']),
                    'classes' => $classes,
                    'activeDays' => $classes->pluck('day')->unique()->count(),
                    'weeklyLectures' => $classes->count(),
                ];
            })
            ->values();
    }

    /**
     * One entry per section, A to Z, narrowed to the chosen section and
     * day.
     *
     * @return Collection<int, array{name: string, classes: Collection<int, TimetableClass>, activeDays: int, weeklyClasses: int, teacherCount: int}>
     */
    #[Computed]
    public function sectionSchedule(): Collection
    {
        $chosen = Explorer::sectionKey($this->selectedSection);
        $day = $this->dayFilter();

        return $this->allClasses()
            ->when($day !== null, fn (Collection $classes): Collection => $classes->where('day', $day))
            ->flatMap(fn (TimetableClass $class): array => $class->sections->pluck('section')
                ->map(fn (string $section): array => ['name' => $section, 'class' => $class])
                ->all())
            ->groupBy('name')
            ->filter(fn (Collection $rows, string $name): bool => $chosen === '' || Explorer::sectionKey($name) === $chosen)
            ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)
            ->map(function (Collection $rows, string $name): array {
                $classes = $this->inScheduleOrder($rows->pluck('class')->unique('id'));

                return [
                    'name' => $name,
                    'classes' => $classes,
                    'activeDays' => $classes->pluck('day')->unique()->count(),
                    'weeklyClasses' => $classes->count(),
                    'teacherCount' => $classes
                        ->flatMap(fn (TimetableClass $class): array => Explorer::splitTeachers($class->teacher))
                        ->map(fn (string $name): string => Explorer::normalize($name))
                        ->unique()
                        ->count(),
                ];
            })
            ->values();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function sectionsList(): array
    {
        $sections = $this->allClasses()
            ->flatMap(fn (TimetableClass $class): array => $class->sections->pluck('section')->all())
            ->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->all();

        return array_values(array_map('strval', $sections));
    }

    /**
     * Each room with its floor, weekly class count and, per day, what is
     * booked and which slots are free; narrowed to the chosen room and day.
     *
     * @return Collection<int, array{name: string, floor: string|null, totalClasses: int, days: array<int, array{booked: Collection<int, TimetableClass>, free: list<string>}>}>
     */
    #[Computed]
    public function roomAvailability(): Collection
    {
        return $this->explorer()?->roomAvailability($this->selectedRoom === '' ? null : $this->selectedRoom, $this->dayFilter()) ?? new Collection;
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function roomsList(): array
    {
        return $this->explorer()?->roomNames() ?? [];
    }

    /**
     * Which rooms are free in each time slot, narrowed to the chosen slot
     * and day.
     *
     * @return Collection<int, array{day: int, slot: string, label: string, start: string, end: string, freeRooms: list<string>, occupiedRooms: list<string>, totalRooms: int, freeCount: int}>
     */
    #[Computed]
    public function freeSlotResults(): Collection
    {
        return $this->explorer()?->freeRooms($this->dayFilter(), $this->selectedTime === '' ? null : $this->selectedTime) ?? new Collection;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    #[Computed]
    public function timeSlotsList(): array
    {
        return $this->explorer()?->slotOptions() ?? [];
    }

    /**
     * Monday first, then by start time.
     *
     * @param  Collection<int, TimetableClass>  $classes
     * @return Collection<int, TimetableClass>
     */
    private function inScheduleOrder(Collection $classes): Collection
    {
        return $classes->sortBy([['day', 'asc'], ['starts_at', 'asc']])->values();
    }

    private function initials(string $name): string
    {
        return Str::of($name)
            ->replaceMatches('/^(mr|mrs|ms|miss|dr|prof|engr)\.?\s*/i', '')
            ->explode(' ')->filter()->take(2)
            ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('');
    }

    /**
     * The next three classes: the student's own section when they have one,
     * otherwise the whole department.
     *
     * @return Collection<int, array{class: TimetableClass, daysAhead: int}>
     */
    #[Computed]
    public function upcoming(): Collection
    {
        $section = Auth::user()->hasRole(RoleName::Student->value) ? Auth::user()->student?->section : null;

        return $this->explorer()?->upcoming(now(), 3, $section) ?? new Collection;
    }

    #[Computed]
    public function showsOwnClasses(): bool
    {
        return Auth::user()->hasRole(RoleName::Student->value) && Auth::user()->student?->section !== null;
    }

    /**
     * @return Collection<int, array{name: string, total: int, hours: float, subjects: string}>
     */
    #[Computed]
    public function busiestTeachers(): Collection
    {
        return $this->explorer()?->busiestTeachers(3) ?? new Collection;
    }

    /**
     * "Fall 2026", read from the uploaded file's name (e.g.
     * "Timetable_SE_Department_Fall-26.xlsx"); null when it names no term.
     */
    #[Computed]
    public function termLabel(): ?string
    {
        if ($this->version() === null || ! preg_match('/(fall|spring|summer)[\s_-]*(\d{2}|\d{4})/i', $this->version()->original_name, $matches)) {
            return null;
        }

        $year = strlen($matches[2]) === 2 ? '20'.$matches[2] : $matches[2];

        return ucfirst(strtolower($matches[1])).' '.$year;
    }

    #[Computed]
    public function departmentName(): ?string
    {
        $departmentId = $this->version()?->department_id;

        return $departmentId === null ? null : Department::query()->whereKey($departmentId)->value('name');
    }

    /**
     * The signed-in student's own section; null for anyone else or a
     * student who has not chosen one.
     */
    #[Computed]
    public function offersMyTimetable(): bool
    {
        return true;
    }

    #[Computed]
    public function mySection(): ?string
    {
        $section = Auth::user()->student?->section;

        return $section === null || $section === '' ? null : $section;
    }

    public function render(): View
    {
        return view('livewire.student.timetable-explorer');
    }
}
