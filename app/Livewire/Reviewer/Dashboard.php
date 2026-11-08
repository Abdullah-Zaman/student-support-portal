<?php

namespace App\Livewire\Reviewer;

use App\Enums\CorrespondenceType;
use App\Enums\RoleName;
use App\Models\Announcement;
use App\Models\Application;
use App\Models\CorrespondenceMessage;
use App\Models\Department;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * HOD/Dean dashboard: what is waiting for their remark and what they
 * have already handled. Only applications forwarded to them count.
 */
#[Title('Dashboard')]
class Dashboard extends Component
{
    public function mount(): void
    {
        $this->authorize('viewAny', Application::class);
    }

    /**
     * @return array{forwarded: int, awaiting: int, remarked: int, onward: int}
     */
    #[Computed]
    public function counts(): array
    {
        $role = $this->role();

        $perApplication = $this->inbox()
            ->select('applications.id')
            ->withExists([
                'remarks as has_remark' => fn (Builder $query) => $query->where('from_party', $role),
                'forwards as has_forward' => fn (Builder $query) => $query->where('from_party', $role),
            ])
            ->toBase();

        $row = DB::query()->fromSub($perApplication, 'inbox')
            ->selectRaw('COUNT(*) as forwarded, COALESCE(SUM(CASE WHEN has_remark = 0 THEN 1 ELSE 0 END), 0) as awaiting, COALESCE(SUM(CASE WHEN has_remark = 1 THEN 1 ELSE 0 END), 0) as remarked, COALESCE(SUM(CASE WHEN has_forward = 1 THEN 1 ELSE 0 END), 0) as onward')
            ->first();

        app()->instance('reviewer.awaiting.'.Auth::id(), (int) $row->awaiting);

        return [
            'forwarded' => (int) $row->forwarded,
            'awaiting' => (int) $row->awaiting,
            'remarked' => (int) $row->remarked,
            'onward' => (int) $row->onward,
        ];
    }

    /**
     * @return Collection<int, Application>
     */
    #[Computed]
    public function recent(): Collection
    {
        $latestForwarded = CorrespondenceMessage::query()
            ->where('type', CorrespondenceType::Forward)
            ->where('to_party', $this->role())
            ->orderByDesc('created_at')
            ->limit(60)
            ->pluck('application_id')
            ->unique()
            ->values()
            ->all();

        $recent = $this->recentQuery()->whereIn('applications.id', $latestForwarded)->take(5)->get();

        return $recent->count() >= 5 || count($latestForwarded) < 60 ? $recent : $this->recentQuery()->take(5)->get();
    }

    /**
     * @return Builder<Application>
     */
    private function recentQuery(): Builder
    {
        return $this->inbox()
            ->with(['category', 'student.user'])
            ->withMax(['forwards as forwarded_at' => fn (Builder $query) => $query->where('to_party', $this->role())], 'created_at')
            ->orderByDesc('forwarded_at');
    }

    /**
     * The last three announcements of the shared staff list: the HOD's
     * department, or every department of the Dean's faculty.
     *
     * @return Collection<int, Announcement>
     */
    #[Computed]
    public function latestAnnouncements(): Collection
    {
        $user = Auth::user();

        return Announcement::query()
            ->with(['department', 'creator.roles'])
            ->when(
                $user->hasRole(RoleName::Dean->value),
                fn (Builder $query) => $query->whereIn('department_id', Department::query()->where('faculty_id', $user->faculty_id)->select('id')),
                fn (Builder $query) => $query->where('department_id', $user->department_id),
            )
            ->latest()
            ->take(3)
            ->get();
    }

    public function routePrefix(): string
    {
        return $this->role().'.';
    }

    /**
     * @return Builder<Application>
     */
    private function inbox(): Builder
    {
        return Application::query()->forwardedTo(Auth::user())->unfinished();
    }

    private function role(): string
    {
        return Auth::user()->hasRole(RoleName::Dean->value) ? RoleName::Dean->value : RoleName::Hod->value;
    }

    public function render(): View
    {
        return view('livewire.reviewer.dashboard');
    }
}
