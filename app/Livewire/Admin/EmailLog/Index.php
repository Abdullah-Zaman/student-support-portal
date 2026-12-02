<?php

namespace App\Livewire\Admin\EmailLog;

use App\Enums\EmailLogStatus;
use App\Enums\RoleName;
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
 * The email log, one row per student: how many emails they got, how many
 * were sent, failed or are still queued, and when the last one went out.
 * An Admin Officer sees the students of their own department (recent
 * emails only); the Super Admin sees every student and every email.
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
     * One entry per student, newest email first. The status filter keeps
     * the students who have at least one email with that status; the
     * counts on each row always cover all of the student's emails.
     *
     * @return LengthAwarePaginator<int, EmailLog>
     */
    #[Computed]
    public function students(): LengthAwarePaginator
    {
        $this->authorize('viewAny', EmailLog::class);

        $search = mb_substr(trim($this->search), 0, 100);
        $status = EmailLogStatus::tryFrom($this->status);

        return $this->visibleLogs()
            ->whereNotNull('user_id')
            ->with(['user.student', 'user.department'])
            ->when($status !== null, fn (Builder $query) => $query->whereIn('user_id', $this->visibleLogs()->where('status', $status)->select('user_id')))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '\%_').'%';

                $query->where(function (Builder $query) use ($like): void {
                    $query->whereHas('user', fn (Builder $query) => $query->where('name', 'like', $like))
                        ->orWhereHas('user.student', fn (Builder $query) => $query->where('registration_no', 'like', $like));
                });
            })
            ->selectRaw('user_id, count(*) as total_count')
            ->selectRaw('sum(status = ?) as sent_count', [EmailLogStatus::Sent->value])
            ->selectRaw('sum(status = ?) as failed_count', [EmailLogStatus::Failed->value])
            ->selectRaw('sum(status = ?) as queued_count', [EmailLogStatus::Queued->value])
            ->selectRaw('max(created_at) as last_email_at')
            ->groupBy('user_id')
            ->orderByDesc('last_email_at')
            ->orderBy('user_id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Email totals for the tiles.
     *
     * @return array{all: int, sent: int, failed: int, queued: int}
     */
    #[Computed]
    public function counts(): array
    {
        $this->authorize('viewAny', EmailLog::class);

        $counts = $this->visibleLogs()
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

    /**
     * How many students have at least one email of each status, for the
     * filter pills.
     *
     * @return array{all: int, sent: int, failed: int, queued: int}
     */
    #[Computed]
    public function studentCounts(): array
    {
        $this->authorize('viewAny', EmailLog::class);

        $counts = $this->visibleLogs()
            ->whereNotNull('user_id')
            ->selectRaw('status, count(distinct user_id) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $count = fn (EmailLogStatus $status): int => (int) ($counts[$status->value] ?? 0);

        return [
            'all' => $this->visibleLogs()->whereNotNull('user_id')->distinct()->count('user_id'),
            'sent' => $count(EmailLogStatus::Sent),
            'failed' => $count(EmailLogStatus::Failed),
            'queued' => $count(EmailLogStatus::Queued),
        ];
    }

    #[Computed]
    public function isSuperAdmin(): bool
    {
        return Auth::user()->hasRole(RoleName::SuperAdmin->value);
    }

    public function render(): View
    {
        return view('livewire.admin.email-log.index');
    }

    /**
     * @return Builder<EmailLog>
     */
    private function visibleLogs(): Builder
    {
        return EmailLog::query()->visibleTo(Auth::user());
    }
}
