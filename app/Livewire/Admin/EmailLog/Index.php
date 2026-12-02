<?php

namespace App\Livewire\Admin\EmailLog;

use App\Enums\EmailLogStatus;
use App\Models\EmailLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The Admin Officer's log of every email sent to students of their own
 * department, with what became of each one.
 */
#[Title('Email Log')]
class Index extends Component
{
    use WithPagination;

    public const PER_PAGE = 25;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('viewAny', EmailLog::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function filterByStatus(string $status): void
    {
        $this->status = EmailLogStatus::tryFrom($status) !== null ? $status : '';
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, EmailLog>
     */
    #[Computed]
    public function logs(): LengthAwarePaginator
    {
        $this->authorize('viewAny', EmailLog::class);

        $search = mb_substr(trim($this->search), 0, 100);
        $status = EmailLogStatus::tryFrom($this->status);

        return $this->departmentLogs()
            ->with(['user.student', 'application'])
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '\\%_').'%';

                $query->where(function (Builder $query) use ($like): void {
                    $query->whereHas('user', fn (Builder $query) => $query->where('name', 'like', $like))
                        ->orWhereHas('user.student', fn (Builder $query) => $query->where('registration_no', 'like', $like));
                });
            })
            ->latest()
            ->latest('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * @return array{all: int, sent: int, failed: int, queued: int}
     */
    #[Computed]
    public function counts(): array
    {
        $this->authorize('viewAny', EmailLog::class);

        $counts = $this->departmentLogs()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $count = fn (EmailLogStatus $status): int => (int) ($counts[$status->value] ?? 0);

        return [
            'all' => (int) $counts->sum(),
            'sent' => $count(EmailLogStatus::Sent),
            'failed' => $count(EmailLogStatus::Failed),
            'queued' => $count(EmailLogStatus::Queued),
        ];
    }

    public function render(): View
    {
        return view('livewire.admin.email-log.index');
    }

    /**
     * @return Builder<EmailLog>
     */
    private function departmentLogs(): Builder
    {
        $departmentId = Auth::user()->department_id;

        return EmailLog::query()->whereHas('user', fn (Builder $query) => $query->where('department_id', $departmentId));
    }
}
