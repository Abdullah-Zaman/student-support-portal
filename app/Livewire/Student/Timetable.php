<?php

namespace App\Livewire\Student;

use App\Models\Announcement;
use App\Models\Scopes\AdminDepartmentScope;
use App\Support\Timetable\StudentSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('My Timetable')]
class Timetable extends Component
{
    public int $weekOffset = 0;

    public function previousWeek(): void
    {
        $this->weekOffset--;
        unset($this->weekStart, $this->events);
    }

    public function thisWeek(): void
    {
        $this->weekOffset = 0;
        unset($this->weekStart, $this->events);
    }

    public function nextWeek(): void
    {
        $this->weekOffset++;
        unset($this->weekStart, $this->events);
    }

    /**
     * Monday of the week being shown.
     */
    #[Computed]
    public function weekStart(): CarbonImmutable
    {
        return CarbonImmutable::now(StudentSchedule::TIMEZONE)
            ->startOfWeek()
            ->addWeeks(max(-52, min(52, $this->weekOffset)));
    }

    /**
     * Event announcements of the student's own department that fall in
     * the week shown, as long as the announcement itself is visible.
     *
     * @return Collection<int, Announcement>
     */
    #[Computed]
    public function events(): Collection
    {
        return Announcement::withoutGlobalScope(AdminDepartmentScope::class)
            ->visibleToStudents()
            ->where('department_id', Auth::user()->department_id)
            ->whereBetween('event_date', [$this->weekStart()->toDateString(), $this->weekStart()->addDays(6)->toDateString()])
            ->orderBy('event_start_time')
            ->get();
    }

    #[Computed]
    public function schedule(): StudentSchedule
    {
        $user = Auth::user();

        return StudentSchedule::for($user->student, $user->department_id);
    }

    public function render(): View
    {
        return view('livewire.student.timetable');
    }
}
