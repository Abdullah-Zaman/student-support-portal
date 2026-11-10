<?php

namespace App\Livewire\Admin\Applications;

use App\Actions\Forwarding\ForwardApplication;
use App\Concerns\FiltersByStudentProfile;
use App\Enums\ApplicationPriority;
use App\Enums\ApplicationStatus;
use App\Enums\ForwardTarget;
use App\Enums\RoleName;
use App\Jobs\RunBulkApplicationAction;
use App\Livewire\Attributes\IgnoreRepeatedSubmit;
use App\Livewire\Concerns\HasSubmitToken;
use App\Models\Application;
use App\Models\ApplicationCategory;
use App\Models\Department;
use App\Models\Office;
use App\Models\Student;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Applications')]
class Index extends Component
{
    use FiltersByStudentProfile, HasSubmitToken, WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $priority = '';

    #[Url]
    public string $category_id = '';

    #[Url]
    public string $semester = '';

    #[Url]
    public string $date_from = '';

    #[Url]
    public string $date_to = '';

    #[Url]
    public string $department_id = '';

    /**
     * '' (all), 'any' (forwarded anywhere), or a ForwardTarget value:
     * where the application was last forwarded.
     */
    #[Url]
    public string $forwarded = '';

    #[Url]
    public string $sort = 'created_at';

    #[Url]
    public string $direction = 'desc';

    /**
     * Ids of the applications ticked for a bulk action (Admin Officer only).
     *
     * @var array<int, string>
     */
    public array $selected = [];

    public string $bulk_status = '';

    public string $bulk_priority = '';

    public string $bulk_recipient = '';

    public string $bulk_note = '';

    /**
     * The batch whose result the page is waiting to show as a toast.
     */
    #[Locked]
    public string $bulkBatchId = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Application::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'priority', 'category_id', 'semester', 'date_from', 'date_to', 'department_id', 'forwarded', ...$this->studentProfileFilterProperties()], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function sortBy(string $column): void
    {
        if ($this->sort === $column) {
            $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sort = $column;
            $this->direction = 'asc';
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status', 'priority', 'category_id', 'semester', 'date_from', 'date_to', 'department_id', 'forwarded', ...$this->studentProfileFilterProperties()]);
        $this->resetPage();
        $this->selected = [];
    }

    #[Computed]
    public function hasActiveFilters(): bool
    {
        return $this->search !== ''
            || $this->status !== ''
            || $this->priority !== ''
            || $this->category_id !== ''
            || $this->semester !== ''
            || $this->date_from !== ''
            || $this->date_to !== ''
            || $this->department_id !== ''
            || $this->forwarded !== ''
            || $this->hasStudentProfileFilters();
    }

    #[Computed]
    public function isSuperAdmin(): bool
    {
        return Auth::user()->hasRole(RoleName::SuperAdmin->value);
    }

    #[Computed]
    public function canBulkAct(): bool
    {
        return Auth::user()->hasRole(RoleName::AdminOfficer->value);
    }

    public function selectPage(): void
    {
        abort_unless($this->canBulkAct(), 403);

        $this->selected = collect($this->applications()->items())->map(fn (Application $application) => (string) $application->id)->all();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    /**
     * Who the Admin Officer may forward to in bulk, as recipient tokens;
     * one that cannot receive right now is flagged.
     *
     * @return list<array{token: string, label: string, unavailable: bool}>
     */
    #[Computed]
    public function bulkRecipients(): array
    {
        $user = Auth::user();
        $departmentId = $user->department_id;
        $facultyId = Department::query()->find($departmentId)?->faculty_id;

        $recipients = [
            ['token' => ForwardTarget::Hod->value, 'label' => __('HOD'), 'unavailable' => User::activeHodForDepartment($departmentId) === null],
            ['token' => ForwardTarget::Dean->value, 'label' => __('Dean'), 'unavailable' => User::activeDeanForFaculty($facultyId) === null],
            ['token' => ForwardTarget::Registrar->value, 'label' => __('Registrar'), 'unavailable' => ForwardApplication::registrarEmail() === null],
        ];

        $offices = Office::query()
            ->selectableBy($user, $departmentId)
            ->with(['contacts' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
            ->orderBy('name')
            ->get();

        foreach ($offices as $office) {
            foreach ($office->contacts as $contact) {
                $recipients[] = ['token' => 'contact:'.$contact->id, 'label' => $office->name.' - '.$contact->name, 'unavailable' => false];
            }
        }

        return $recipients;
    }

    #[IgnoreRepeatedSubmit]
    public function bulkChangeStatus(): bool
    {
        $this->validate(['bulk_status' => ['required', Rule::in(RunBulkApplicationAction::SELECTABLE_STATUSES)]]);

        return $this->startBulk(RunBulkApplicationAction::ACTION_STATUS, $this->bulk_status, 'bulk-status');
    }

    #[IgnoreRepeatedSubmit]
    public function bulkSetPriority(): bool
    {
        $this->validate(['bulk_priority' => ['required', Rule::in(array_column(ApplicationPriority::cases(), 'value'))]]);

        return $this->startBulk(RunBulkApplicationAction::ACTION_PRIORITY, $this->bulk_priority, 'bulk-priority');
    }

    #[IgnoreRepeatedSubmit]
    public function bulkForward(): bool
    {
        $this->validate([
            'bulk_recipient' => ['required', 'string', 'regex:/^(hod|dean|registrar|contact:\d+)$/'],
            'bulk_note' => ['nullable', 'string', 'max:1000'],
        ], [
            'bulk_recipient.required' => __('Choose who to forward to.'),
            'bulk_recipient.regex' => __('Choose a valid recipient.'),
        ]);

        return $this->startBulk(RunBulkApplicationAction::ACTION_FORWARD, $this->bulk_recipient, 'bulk-forward', $this->bulk_note !== '' ? $this->bulk_note : null);
    }

    /**
     * Queues one bulk run on the ticked applications this officer can
     * see. Returns false (so the form can be submitted again) when
     * nothing valid is ticked or too many are.
     */
    private function startBulk(string $action, string $value, string $modal, ?string $note = null): bool
    {
        abort_unless($this->canBulkAct(), 403);

        if (count($this->selected) > RunBulkApplicationAction::MAX_APPLICATIONS) {
            Flux::toast(variant: 'warning', text: __('You can act on at most :max applications at once.', ['max' => RunBulkApplicationAction::MAX_APPLICATIONS]));

            return false;
        }

        $ids = Application::query()
            ->whereKey(array_map('intval', $this->selected))
            ->get(['id'])
            ->map(fn (Application $application) => $application->id)
            ->values()
            ->all();

        if ($ids === []) {
            Flux::toast(variant: 'warning', text: __('Select at least one application.'));

            return false;
        }

        $this->bulkBatchId = (string) Str::uuid();

        RunBulkApplicationAction::dispatch(Auth::user()->id, $this->bulkBatchId, $action, $ids, $value, $note);

        $this->reset('selected', 'bulk_status', 'bulk_priority', 'bulk_recipient', 'bulk_note');
        $this->modal($modal)->close();
        Flux::toast(variant: 'success', text: __('Working on :count applications. The result will appear here.', ['count' => count($ids)]));
        $this->checkBulkResult();

        return true;
    }

    /**
     * Shows the finished run's counts as a toast, once.
     */
    public function checkBulkResult(): void
    {
        if ($this->bulkBatchId === '') {
            return;
        }

        $result = Cache::pull(RunBulkApplicationAction::resultKey(Auth::user()->id, $this->bulkBatchId));

        if ($result === null) {
            return;
        }

        $this->bulkBatchId = '';
        $text = $result['action'] === RunBulkApplicationAction::ACTION_FORWARD
            ? __(':done forwarded, :failed failed', ['done' => $result['succeeded'], 'failed' => $result['failed']])
            : __(':done updated, :failed failed', ['done' => $result['succeeded'], 'failed' => $result['failed']]);

        Flux::toast(variant: $result['failed'] > 0 ? 'warning' : 'success', text: $text);
    }

    /**
     * Only meaningful for Super Admin, but cheap enough to always compute.
     *
     * @return Collection<int, Department>
     */
    #[Computed]
    public function departments(): Collection
    {
        return Department::query()->orderBy('name')->get();
    }

    /**
     * @return LengthAwarePaginator<int, Application>
     */
    #[Computed]
    public function applications(): LengthAwarePaginator
    {
        $query = Application::query()
            ->with(['category', 'student.user', 'unreadStudentResponses', 'latestAdminCorrespondence'])
            ->when($this->search !== '', function (Builder $query) {
                $query->where(function (Builder $query) {
                    $query->whereIn('id', Application::query()->withoutGlobalScopes()->where('application_no', 'like', '%'.trim($this->search).'%')->limit(1000)->pluck('id'))
                        ->orWhereIn('student_id', $this->studentIdsMatching($this->search));
                });
            })
            ->when($this->hasStudentProfileFilters(), fn (Builder $query) => $query->whereIn('student_id', Student::query()->withoutGlobalScopes()->select('id')->tap(fn (Builder $students) => $this->applyStudentProfileFilters($students))))
            ->when($this->status !== '', fn (Builder $query) => $query->where('status', $this->status))
            ->when($this->priority !== '', fn (Builder $query) => $query->where('priority', $this->priority))
            ->when($this->category_id !== '', fn (Builder $query) => $query->where('category_id', $this->category_id))
            ->when($this->semester !== '', fn (Builder $query) => $query->where('semester_at_submission', $this->semester))
            ->when($this->date_from !== '', fn (Builder $query) => $query->whereDate('created_at', '>=', $this->date_from))
            ->when($this->date_to !== '', fn (Builder $query) => $query->whereDate('created_at', '<=', $this->date_to))
            ->when($this->isSuperAdmin() && $this->department_id !== '', fn (Builder $query) => $query->where('department_id', $this->department_id))
            ->when($this->forwarded === 'any', fn (Builder $query) => $query->whereNotNull('forwarded_to'))
            ->when(ForwardTarget::tryFrom($this->forwarded) !== null, fn (Builder $query) => $query->where('forwarded_to', $this->forwarded));

        if ($this->sort === 'priority') {
            $query->orderByPrioritySeverity($this->direction);
        } else {
            $query->orderBy('created_at', $this->direction === 'asc' ? 'asc' : 'desc');
        }

        return $query->paginate(15);
    }

    /**
     * @return Collection<int, ApplicationCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return ApplicationCategory::query()
            ->when($this->isSuperAdmin() && $this->department_id !== '', fn (Builder $query) => $query->where('department_id', $this->department_id))
            ->orderBy('sort_order')
            ->get();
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
     * @return array<string, string>
     */
    #[Computed]
    public function priorities(): array
    {
        return array_combine(
            array_map(fn (ApplicationPriority $priority) => $priority->value, ApplicationPriority::cases()),
            array_map(fn (ApplicationPriority $priority) => Str::headline($priority->value), ApplicationPriority::cases()),
        );
    }

    public function render(): View
    {
        return view('livewire.admin.applications.index');
    }
}
