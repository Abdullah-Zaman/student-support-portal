<?php

namespace App\Livewire\Student;

use App\Enums\TimetableVersionStatus;
use App\Models\Department;
use App\Models\TimetableClass;
use App\Models\TimetableVersion;
use App\Support\Timetable\TimetableExplorer as Explorer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Department Timetable')]
class TimetableExplorer extends Component
{
    public const MODES = ['teacher', 'subject', 'room', 'section'];

    public const RESULT_LIMIT = 10;

    public string $mode = 'teacher';

    public string $term = '';

    public string $day = '';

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
        if (! in_array($this->mode, self::MODES, true)) {
            $this->mode = 'teacher';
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

    public function render(): View
    {
        return view('livewire.student.timetable-explorer');
    }
}
