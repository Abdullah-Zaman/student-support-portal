<?php

namespace App\Livewire\Reviewer\Applications;

use App\Concerns\FiltersByStudentProfile;
use App\Enums\ApplicationStatus;
use App\Enums\CorrespondenceType;
use App\Enums\RoleName;
use App\Models\Application;
use App\Models\CorrespondenceMessage;
use App\Models\Program;
use App\Models\Student;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * "Forwarded to me" for an HOD or Dean: only applications forwarded to
 * them (Application::forwardedTo), with status and student filters.
 */
#[Title('Forwarded to me')]
class Index extends Component
{
    use FiltersByStudentProfile, WithPagination;

    #[Url]
    public string $status = '';

    #[Url]
    public string $view = '';

    #[Url(as: 'q')]
    public string $search = '';

    /**
     * Required by FiltersByStudentProfile; reviewers have no department picker.
     */
    public string $department_id = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Application::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'view', 'search', ...$this->studentProfileFilterProperties()], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['status', 'view', 'search', ...$this->studentProfileFilterProperties()]);
        $this->resetPage();
    }

    public function isSuperAdmin(): bool
    {
        return false;
    }

    #[Computed]
    public function hasActiveFilters(): bool
    {
        return $this->status !== '' || $this->view !== '' || trim($this->search) !== '' || $this->hasStudentProfileFilters();
    }

    /**
     * @return LengthAwarePaginator<int, Application>
     */
    #[Computed]
    public function applications(): LengthAwarePaginator
    {
        $role = $this->role();

        return Application::query()
            ->withinReviewerScope(Auth::user())
            ->with([
                'category',
                'student.user',
                'student.program',
                'forwards' => fn ($query) => $query->where('to_party', $role)->latest('id'),
                'remarks' => fn ($query) => $query->where('from_party', $role)->latest('id'),
            ])
            ->joinSub($this->forwardedMessages($role), 'latest_forwards', 'latest_forwards.application_id', '=', 'applications.id')
            ->select('applications.*', 'latest_forwards.forwarded_at')
            ->when($this->status !== '', fn (Builder $query) => $query->where('status', $this->status))
            ->when($this->view === 'awaiting', fn (Builder $query) => $query->whereDoesntHave('remarks', fn (Builder $remarks) => $remarks->where('from_party', $role)))
            ->when($this->view === 'remarked', fn (Builder $query) => $query->whereHas('remarks', fn (Builder $remarks) => $remarks->where('from_party', $role)))
            ->when($this->view === 'onward', fn (Builder $query) => $query->whereHas('forwards', fn (Builder $forwards) => $forwards->where('from_party', $role)))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where('applications.application_no', 'like', '%'.addcslashes(mb_substr(trim($this->search), 0, 40), '\\%_').'%'))
            ->when($this->hasStudentProfileFilters(), fn (Builder $query) => $query->whereHas('student', fn (Builder $query) => $this->applyStudentProfileFilters($query)))
            ->orderByDesc('forwarded_at')
            ->paginate(15);
    }

    /**
     * One row per application the reviewer may see, with the date of the
     * latest forward to their role (null when only visible through a
     * conversation they take part in).
     *
     * @return Builder<CorrespondenceMessage>
     */
    private function forwardedMessages(string $role, bool $withDate = true): Builder
    {
        $userId = Auth::id();

        return CorrespondenceMessage::query()
            ->when(
                $withDate,
                fn (Builder $query) => $query->selectRaw('application_id, max(case when to_party = ? and type = ? then created_at end) as forwarded_at', [$role, CorrespondenceType::Forward->value]),
                fn (Builder $query) => $query->select('application_id'),
            )
            ->where(fn (Builder $query) => $query
                ->where('to_party', $role)
                ->orWhereIn('id', DB::table('correspondence_message_participants')->select('correspondence_message_id')->where('user_id', $userId)))
            ->groupBy('application_id');
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function statuses(): array
    {
        return array_combine(
            array_map(fn (ApplicationStatus $status) => $status->value, ApplicationStatus::cases()),
            array_map(fn (ApplicationStatus $status) => Str::headline($status->value), ApplicationStatus::cases()),
        );
    }

    /**
     * Programs of the HOD's department, or of every department in the
     * Dean's faculty.
     *
     * @return Collection<int, Program>
     */
    #[Computed]
    public function programs(): Collection
    {
        $user = Auth::user();

        return Program::query()
            ->when(
                $user->hasRole(RoleName::Dean->value),
                fn (Builder $query) => $query->whereHas('department', fn (Builder $query) => $query->where('faculty_id', $user->faculty_id)),
                fn (Builder $query) => $query->where('department_id', $user->department_id),
            )
            ->orderBy('name')
            ->get();
    }

    /**
     * Batches of the students whose applications were forwarded here.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function batches(): array
    {
        $batches = Application::query()
            ->withinReviewerScope(Auth::user())
            ->whereIn('applications.id', $this->forwardedMessages($this->role(), false))
            ->join('students', 'students.id', '=', 'applications.student_id')
            ->distinct()
            ->pluck('students.batch')
            ->sortByDesc(fn (string $batch) => substr($batch, 1).($batch[0] === 'F' ? '1' : '0'))
            ->values()
            ->all();

        return array_combine($batches, array_map(Student::labelForBatch(...), $batches));
    }

    public function routePrefix(): string
    {
        return $this->role().'.';
    }

    private function role(): string
    {
        return Auth::user()->hasRole(RoleName::Dean->value) ? RoleName::Dean->value : RoleName::Hod->value;
    }

    public function render(): View
    {
        return view('livewire.reviewer.applications.index');
    }
}
