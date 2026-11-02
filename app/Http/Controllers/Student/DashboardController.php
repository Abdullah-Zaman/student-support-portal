<?php

namespace App\Http\Controllers\Student;

use App\Enums\ApplicationStatus;
use App\Enums\MessageType;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Application;
use App\Models\ApplicationEvent;
use App\Models\ApplicationMessage;
use App\Support\Timetable\StudentSchedule;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $student = Auth::user()->student;

        $applications = Application::query()
            ->where('student_id', $student->id)
            ->with('category')
            ->latest()
            ->take(4)
            ->get();

        $recentlyClosed = Application::query()
            ->where('student_id', $student->id)
            ->recentlyClosedForStudent()
            ->with('category')
            ->orderByDesc('finished_at')
            ->get();

        $openRequests = ApplicationMessage::query()
            ->whereIn('type', [MessageType::InfoRequest->value, MessageType::DocumentRequest->value])
            ->whereNull('responded_at')
            ->whereNull('cancelled_at')
            ->whereHas('application', fn ($query) => $query->where('student_id', $student->id))
            ->with('application')
            ->latest()
            ->get();

        $latestEvents = ApplicationEvent::query()
            ->whereHas('application', fn ($query) => $query->where('student_id', $student->id))
            ->where('visible_to_student', true)
            ->with('application')
            ->latest('created_at')
            ->take(5)
            ->get();

        $stats = [
            'total' => Application::query()->where('student_id', $student->id)->count(),
            'waiting_on_you' => Application::query()->where('student_id', $student->id)->where('status', ApplicationStatus::InfoRequired)->count(),
            'processing' => Application::query()->where('student_id', $student->id)->whereIn('status', [ApplicationStatus::UnderReview, ApplicationStatus::InProgress])->count(),
            'resolved' => Application::query()->where('student_id', $student->id)->where('status', ApplicationStatus::Resolved)->count(),
        ];

        $announcements = Announcement::query()
            ->where('department_id', Auth::user()->department_id)
            ->visibleToStudents()
            ->orderByRaw('COALESCE(publish_at, created_at) desc')
            ->take(3)
            ->get();

        return view('student.dashboard', [
            'schedule' => StudentSchedule::for($student, Auth::user()->department_id),
            'applications' => $applications,
            'recentlyClosed' => $recentlyClosed,
            'openRequest' => $openRequests->first(),
            'openRequestCount' => $openRequests->count(),
            'latestEvents' => $latestEvents,
            'stats' => $stats,
            'announcements' => $announcements,
        ]);
    }
}
