<?php

namespace App\Livewire\Admin\CounselingSchedules;

use App\Models\CounselingSchedule;
use App\Models\TimetableClass;
use App\Models\TimetableVersion;
use App\Support\Timetable\TimetableExplorer;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Counseling Hours')]
class Index extends Component
{
    #[Locked]
    public ?int $editingId = null;

    public string $teacher_name = '';

    /** @var list<string> */
    public array $days = [];

    public string $starts_at = '';

    public string $ends_at = '';

    public string $location = '';

    public string $search = '';

    #[Locked]
    public ?int $deleteId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', CounselingSchedule::class);
    }

    /**
     * @return Collection<int, CounselingSchedule>
     */
    #[Computed]
    public function schedules(): Collection
    {
        $departmentId = Auth::user()->department_id;

        if ($departmentId === null) {
            return new Collection;
        }

        return CounselingSchedule::query()
            ->where('department_id', $departmentId)
            ->when($this->search !== '', fn ($query) => $query->where('teacher_name', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%'))
            ->inOrder()
            ->get();
    }

    /**
     * Distinct teacher names from the published timetable, for the dropdown.
     *
     * @return list<string>
     */
    #[Computed]
    public function teacherNames(): array
    {
        $version = TimetableVersion::publishedForDepartment(Auth::user()->department_id);

        if ($version === null) {
            return [];
        }

        $names = TimetableClass::query()
            ->where('timetable_version_id', $version->id)
            ->whereNotNull('teacher')
            ->where('teacher', '!=', '')
            ->distinct()
            ->pluck('teacher')
            ->flatMap(fn (string $cell): array => TimetableExplorer::splitTeachers($cell))
            ->unique(fn (string $name): string => TimetableExplorer::normalize($name))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->all();

        return array_values($names);
    }

    public function startCreate(): void
    {
        $this->authorize('create', CounselingSchedule::class);
        $this->resetForm();
        Flux::modal('counseling-form')->show();
    }

    public function startEdit(int $id): void
    {
        $schedule = CounselingSchedule::findOrFail($id);
        $this->authorize('update', $schedule);

        $this->editingId = $schedule->id;
        $this->teacher_name = $schedule->teacher_name;
        $this->days = [(string) $schedule->day];
        $this->starts_at = substr($schedule->starts_at, 0, 5);
        $this->ends_at = substr($schedule->ends_at, 0, 5);
        $this->location = $schedule->location ?? '';

        Flux::modal('counseling-form')->show();
    }

    public function save(): void
    {
        $this->authorize('create', CounselingSchedule::class);

        $validated = $this->validate([
            'teacher_name' => ['required', 'string', 'max:150'],
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['required', 'integer', 'between:1,7'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'location' => ['nullable', 'string', 'max:100'],
        ]);

        $departmentId = Auth::user()->department_id;
        $userId = Auth::id();

        if ($this->editingId !== null) {
            $schedule = CounselingSchedule::findOrFail($this->editingId);
            $this->authorize('update', $schedule);

            $schedule->update([
                'teacher_name' => $validated['teacher_name'],
                'day' => $validated['days'][0],
                'starts_at' => $validated['starts_at'],
                'ends_at' => $validated['ends_at'],
                'location' => $validated['location'] ?: null,
            ]);

            Flux::toast(variant: 'success', text: __('Counseling hours updated.'));
        } else {
            foreach ($validated['days'] as $day) {
                CounselingSchedule::create([
                    'department_id' => $departmentId,
                    'teacher_name' => $validated['teacher_name'],
                    'day' => $day,
                    'starts_at' => $validated['starts_at'],
                    'ends_at' => $validated['ends_at'],
                    'location' => $validated['location'] ?: null,
                    'created_by' => $userId,
                ]);
            }

            Flux::toast(variant: 'success', text: __('Counseling hours added.'));
        }

        Flux::modal('counseling-form')->close();
        $this->resetForm();
        unset($this->schedules);
    }

    public function confirmDelete(int $id): void
    {
        $schedule = CounselingSchedule::findOrFail($id);
        $this->authorize('delete', $schedule);
        $this->deleteId = $id;
        Flux::modal('confirm-delete-counseling')->show();
    }

    public function delete(): void
    {
        if ($this->deleteId === null) {
            return;
        }

        $schedule = CounselingSchedule::findOrFail($this->deleteId);
        $this->authorize('delete', $schedule);
        $schedule->delete();

        $this->deleteId = null;
        Flux::modal('confirm-delete-counseling')->close();
        Flux::toast(variant: 'success', text: __('Counseling hours removed.'));
        unset($this->schedules);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->teacher_name = '';
        $this->days = [];
        $this->starts_at = '';
        $this->ends_at = '';
        $this->location = '';
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.admin.counseling-schedules.index');
    }
}
