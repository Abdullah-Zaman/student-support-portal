<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationPriority;
use App\Enums\ApplicationStatus;
use App\Enums\MessageType;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Application;
use App\Models\ApplicationEvent;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Statuses that keep an application in the active queue.
     */
    private const OPEN_STATUSES = [
        ApplicationStatus::Submitted,
        ApplicationStatus::UnderReview,
        ApplicationStatus::InfoRequired,
        ApplicationStatus::InProgress,
    ];

    public function __invoke(Request $request): View
    {
        $openQuery = fn () => Application::query()->whereIn('status', self::OPEN_STATUSES);

        $counts = Application::query()
            ->whereIn('status', self::OPEN_STATUSES)
            ->selectRaw('status, COUNT(*) as total, SUM(CASE WHEN priority = ? THEN 1 ELSE 0 END) as urgent', [ApplicationPriority::Urgent->value])
            ->groupBy('status')
            ->toBase()
            ->get()
            ->keyBy('status');

        $stats = [
            'new' => (int) ($counts[ApplicationStatus::Submitted->value]->total ?? 0),
            'under_review' => (int) ($counts[ApplicationStatus::UnderReview->value]->total ?? 0),
            'waiting_on_student' => (int) ($counts[ApplicationStatus::InfoRequired->value]->total ?? 0),
            'in_progress' => (int) ($counts[ApplicationStatus::InProgress->value]->total ?? 0),
            'urgent' => (int) $counts->sum('urgent'),
        ];

        $openTotal = (int) $counts->sum('total');

        $openApplications = $openQuery()
            ->with(['category', 'student' => fn ($query) => $query->withCount('applications'), 'student.user'])
            ->orderByPrioritySeverity('desc')
            ->orderBy('updated_at', 'desc')
            ->take(6)
            ->get();

        $needsAttentionQuery = fn () => $openQuery()
            ->where(function (Builder $query) {
                $query->where('priority', ApplicationPriority::Urgent)
                    ->orWhere('updated_at', '<=', now()->subDays(3))
                    ->orWhereHas('unreadStudentResponses');
            });

        $needsAttentionTotal = $needsAttentionQuery()->count();

        $needsAttention = $needsAttentionQuery()
            ->with(['category', 'student.user', 'unreadStudentResponses'])
            ->orderByRaw(
                'case when applications.priority = ? or exists ('
                .'select 1 from application_messages where application_messages.application_id = applications.id '
                .'and application_messages.type = ? and application_messages.read_at is null'
                .') then 0 else 1 end',
                [ApplicationPriority::Urgent->value, MessageType::StudentResponse->value],
            )
            ->orderBy('updated_at')
            ->take(5)
            ->get();

        $recentActivity = ApplicationEvent::query()
            ->whereHas('application', fn (Builder $query) => $query->where('department_id', $request->user()->department_id))
            ->with('application')
            ->latest('created_at')
            ->take(5)
            ->get();

        $latestAnnouncements = Announcement::query()
            ->with('creator.roles')
            ->where('department_id', $request->user()->department_id)
            ->latest()
            ->take(3)
            ->get();

        return view('admin.dashboard', [
            'latestAnnouncements' => $latestAnnouncements,
            'stats' => $stats,
            'openTotal' => $openTotal,
            'openApplications' => $openApplications,
            'needsAttention' => $needsAttention,
            'needsAttentionTotal' => $needsAttentionTotal,
            'recentActivity' => $recentActivity,
        ]);
    }
}
