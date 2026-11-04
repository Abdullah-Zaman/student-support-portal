<?php

namespace App\Livewire\Admin\Verifications;

use App\Enums\RoleName;
use App\Enums\VerificationStatus;
use App\Livewire\Concerns\ReviewsStudentVerifications;
use App\Models\StudentVerification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Student verification')]
class Index extends Component
{
    use ReviewsStudentVerifications, WithPagination;

    #[Url]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('viewAny', StudentVerification::class);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function isSuperAdmin(): bool
    {
        return Auth::user()->hasRole(RoleName::SuperAdmin->value);
    }

    /**
     * Students whose card needs a person to look at it, or whose card was
     * turned down and who have not uploaded a new one yet. An Admin
     * Officer only sees their own department.
     *
     * @return LengthAwarePaginator<int, StudentVerification>
     */
    #[Computed]
    public function verifications(): LengthAwarePaginator
    {
        $isApprovedFilter = $this->status === VerificationStatus::Approved->value;

        $statuses = in_array($this->status, [VerificationStatus::NeedsReview->value, VerificationStatus::Rejected->value], true)
            ? [VerificationStatus::from($this->status)]
            : [VerificationStatus::NeedsReview, VerificationStatus::Rejected];

        return StudentVerification::query()
            ->when(
                $isApprovedFilter,
                fn (Builder $query) => $query->where('status', VerificationStatus::Approved),
                fn (Builder $query) => $query->whereIn('status', $statuses),
            )
            ->when(! $this->isSuperAdmin(), fn (Builder $query) => $query->whereHas(
                'student.user',
                fn (Builder $query) => $query->where('department_id', Auth::user()->department_id),
            ))
            ->with(['student.user.department', 'student.program', 'reviewer'])
            ->when(
                $isApprovedFilter,
                fn (Builder $query) => $query->orderByRaw('coalesce(reviewed_at, updated_at) desc'),
                fn (Builder $query) => $query
                    ->orderByRaw('case status when ? then 0 else 1 end', [VerificationStatus::NeedsReview->value])
                    ->oldest('updated_at'),
            )
            ->paginate(15);
    }

    public function render(): View
    {
        return view('livewire.admin.verifications.index');
    }
}
