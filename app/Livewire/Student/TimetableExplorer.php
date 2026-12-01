<?php

namespace App\Livewire\Student;

use App\Enums\RoleName;
use App\Enums\TimetableVersionStatus;
use App\Models\Department;
use App\Models\TimetableClass;
use App\Models\TimetableVersion;
use App\Support\Timetable\TimetableExplorer as Explorer;
use Carbon\CarbonImmutable;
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

    public const DISPLAYS = ['weekly', 'daily', 'list'];

    public const RESULT_LIMIT = 10;

    public string $mode = 'teacher';

    public string $term = '';

    public string $day = '';

    public string $display = 'weekly';

    public int $offset = 0;

    public bool $showAll = false;

    public function mount(): void
    {
        $this->authorize('exploreDepartment', TimetableVersion::class);
    }

    /**
     * The user's own department. Someone without one (Super Admin, Dean)
     * sees the latest published timetable, within their faculty if they
     * have one.
     */
    private function departmentId(): ?int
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

    public function updatedMode(): void
    {
        $this->showAll = false;

        if (! in_array($this->mode, self::MODES, true)) {
            $this->mode = 'teacher';
        }
    }

    public function updatedTerm(): void
    {
        $this->showAll = false;
    }

    public function updatedDay(): void
    {
        $this->showAll = false;
    }

    public function searchTeacher(string $name): void
    {
        $this->mode = 'teacher';
        $this->term = Str::limit(trim($name), 100, '');
        $this->showAll = false;
    }

    public function showFreeSlots(): void
    {
        $this->mode = 'room';
        $this->display = 'list';
        $this->showAll = false;
    }

    public function updatedDisplay(): void
    {
        $this->offset = 0;
        $this->showAll = false;

        if (! in_array($this->display, self::DISPLAYS, true)) {
            $this->display = 'weekly';
        }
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
     * All classes of the chosen day when no search term is typed.
     *
     * @return Collection<int, TimetableClass>|null
     */
    #[Computed]
    public function dayOnlyClasses(): ?Collection
    {
        $day = $this->dayFilter();

        if ($this->explorer() === null || $day === null || Explorer::normalize($this->term) !== '') {
            return null;
        }

        return $this->explorer()->dayClasses($day);
    }

    /**
     * @return array{items: Collection<int, mixed>, total: int}|null
     */
    #[Computed]
    public function results(): ?array
    {
        $term = Explorer::normalize($this->term);

        if ($this->explorer() === null || $term === '') {
            return null;
        }

        $day = $this->dayFilter();

        $matches = match ($this->mode) {
            'subject' => $this->explorer()->subjects($term, $day),
            'room' => $this->explorer()->rooms($term, $day),
            'section' => $this->explorer()->sections($term, $day),
            default => $this->explorer()->teachers($term, $day),
        };

        return [
            'items' => $matches->take(self::RESULT_LIMIT),
            'total' => $matches->count(),
        ];
    }

    /**
     * The date the daily view shows: today moved by the offset, or, when a
     * day pill is chosen, that weekday of the same week.
     */
    #[Computed]
    public function dailyDate(): CarbonImmutable
    {
        $reference = now()->toImmutable()->startOfDay()->addDays(max(-366, min(366, $this->offset)));
        $chosen = $this->dayFilter();

        return $chosen === null ? $reference : $reference->startOfWeek()->addDays($chosen - 1);
    }

    #[Computed]
    public function dailyDay(): int
    {
        return $this->dailyDate()->dayOfWeekIso;
    }

    /**
     * Monday of the week the grid shows.
     */
    #[Computed]
    public function weekStart(): CarbonImmutable
    {
        return $this->display === 'daily'
            ? $this->dailyDate()->startOfWeek()
            : now()->toImmutable()->startOfWeek()->addWeeks(max(-52, min(52, $this->offset)));
    }

    #[Computed]
    public function dateLabel(): string
    {
        if ($this->display === 'daily') {
            return __($this->dailyDate()->englishDayOfWeek).', '.$this->dailyDate()->format('j M Y');
        }

        $start = $this->weekStart();
        $end = $start->addDays(6);

        return $start->year === $end->year
            ? $start->format('j M').' – '.$end->format('j M, Y')
            : $start->format('j M Y').' – '.$end->format('j M Y');
    }

    public function previous(): void
    {
        $this->shift(-1);
    }

    public function next(): void
    {
        $this->shift(1);
    }

    public function goToToday(): void
    {
        $this->offset = 0;

        if ($this->display === 'daily') {
            $this->day = '';
        }
    }

    private function shift(int $step): void
    {
        if ($this->display === 'daily') {
            $target = $this->dailyDate()->addDays($step);
            $this->offset = max(-366, min(366, (int) round(now()->startOfDay()->diffInDays($target, false))));
            $this->day = '';

            return;
        }

        $this->offset = max(-52, min(52, $this->offset + $step));
    }

    /**
     * @return Collection<int, TimetableClass>
     */
    #[Computed]
    public function allClasses(): Collection
    {
        return $this->explorer()?->allClasses() ?? new Collection;
    }

    public function showAllClasses(): void
    {
        $this->display = 'list';
        $this->term = '';
        $this->day = '';
        $this->showAll = true;
    }

    /**
     * The classes the weekly and daily grids draw: those of the current
     * search, or the whole day when only a day is chosen (or, in the daily
     * view, nothing is typed).
     *
     * @return Collection<int, TimetableClass>
     */
    #[Computed]
    public function gridClasses(): Collection
    {
        $results = $this->results();

        if ($results !== null) {
            $classes = $results['items']->flatMap(fn (mixed $item): Collection => is_array($item) ? $this->classesOfItem($item) : collect());
        } elseif ($this->dayOnlyClasses() !== null) {
            $classes = $this->dayOnlyClasses();
        } elseif ($this->display === 'daily' && $this->explorer() !== null) {
            $classes = $this->explorer()->dayClasses($this->dailyDay());
        } else {
            return new Collection;
        }

        if ($this->display === 'daily') {
            $classes = $classes->where('day', $this->dailyDay());
        }

        return $classes->unique('id')->values();
    }

    /**
     * @param  array{byDay?: iterable<Collection<int, TimetableClass>>, days?: array<int, array{booked: Collection<int, TimetableClass>}>, classes?: Collection<int, TimetableClass>}  $item
     * @return Collection<int, TimetableClass>
     */
    private function classesOfItem(array $item): Collection
    {
        $classes = new Collection;

        if ($this->mode === 'teacher') {
            foreach ($item['byDay'] ?? [] as $dayClasses) {
                $classes = $classes->concat($dayClasses);
            }
        } elseif ($this->mode === 'room') {
            foreach ($item['days'] ?? [] as $dayData) {
                $classes = $classes->concat($dayData['booked']);
            }
        } elseif (isset($item['classes'])) {
            $classes = $classes->concat($item['classes']);
        }

        return $classes->values();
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

    #[Computed]
    public function departmentName(): ?string
    {
        $departmentId = $this->version()?->department_id;

        return $departmentId === null ? null : Department::query()->whereKey($departmentId)->value('name');
    }

    /**
     * Where each quick action leads for the signed-in role; null when that
     * page is not available to them.
     *
     * @return array{timetable: ?string, counseling: ?string, support: ?string}
     */
    #[Computed]
    public function quickLinks(): array
    {
        $user = Auth::user();

        return match (true) {
            $user->hasRole(RoleName::Student->value) => [
                'timetable' => route('student.timetable'),
                'counseling' => route('student.counseling-hours'),
                'support' => route('student.applications.create'),
            ],
            $user->hasRole(RoleName::AdminOfficer->value) => [
                'timetable' => null,
                'counseling' => route('admin.counseling-hours.index'),
                'support' => route('support.create'),
            ],
            $user->hasAnyRole([RoleName::Hod->value, RoleName::Dean->value]) => [
                'timetable' => null,
                'counseling' => null,
                'support' => route('support.create'),
            ],
            $user->hasRole(RoleName::SuperAdmin->value) => [
                'timetable' => null,
                'counseling' => null,
                'support' => route('super-admin.support.index'),
            ],
            default => ['timetable' => null, 'counseling' => null, 'support' => null],
        };
    }

    public function render(): View
    {
        return view('livewire.student.timetable-explorer');
    }
}
