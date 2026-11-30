<?php

namespace App\Livewire\Student;

use App\Models\CounselingSchedule;
use App\Models\Scopes\AdminDepartmentScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Counseling Hours')]
class CounselingHours extends Component
{
    public string $search = '';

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
        return CounselingSchedule::withoutGlobalScope(AdminDepartmentScope::class)
            ->where('department_id', Auth::user()->department_id)
            ->when($this->search !== '', fn ($query) => $query->where('teacher_name', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%'))
            ->inOrder()
            ->get();
    }

    public function render(): View
    {
        return view('livewire.student.counseling-hours');
    }
}
