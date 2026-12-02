<?php

namespace App\Livewire\Admin\EmailLog;

use App\Enums\EmailLogStatus;
use App\Enums\RoleName;
use App\Models\Application;
use App\Models\EmailLog;
use App\Models\Student;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Every email sent to one student, grouped by application, with the
 * status each email was about, whether it went out, and for emails still
 * waiting in the queue when the next attempt is due.
 */
#[Title('Student emails')]
class Show extends Component
{
    #[Locked]
    public Student $student;

    public function mount(Student $student): void
    {
        $this->authorize('viewStudent', [EmailLog::class, $student]);

        $this->student = $student->load(['user.department', 'program']);
    }

    /**
     * @return EloquentCollection<int, EmailLog>
     */
    #[Computed]
    public function logs(): EloquentCollection
    {
        $this->authorize('viewStudent', [EmailLog::class, $this->student]);

        return EmailLog::query()
            ->visibleTo(Auth::user())
            ->where('user_id', $this->student->user_id)
            ->oldest()
            ->oldest('id')
            ->get();
    }

    /**
     * @return array{total: int, sent: int, failed: int, queued: int, retried: int}
     */
    #[Computed]
    public function stats(): array
    {
        $logs = $this->logs();

        return [
            'total' => $logs->count(),
            'sent' => $logs->where('status', EmailLogStatus::Sent)->count(),
            'failed' => $logs->where('status', EmailLogStatus::Failed)->count(),
            'queued' => $logs->where('status', EmailLogStatus::Queued)->count(),
            'retried' => $logs->filter(fn (EmailLog $log): bool => $log->wasRetried())->count(),
        ];
    }

    /**
     * The student's applications that have emails, newest first, with the
     * emails of each in the order they were sent.
     *
     * @return Collection<int, array{application: Application, logs: EloquentCollection<int, EmailLog>}>
     */
    #[Computed]
    public function applications(): Collection
    {
        $logs = $this->logs();

        return Application::query()
            ->with('category')
            ->whereIn('id', $logs->pluck('application_id')->filter()->unique()->values())
            ->latest()
            ->get()
            ->map(fn (Application $application): array => [
                'application' => $application,
                'logs' => $logs->where('application_id', $application->id)->values(),
            ]);
    }

    /**
     * Emails that are not about any application.
     *
     * @return Collection<int, EmailLog>
     */
    #[Computed]
    public function otherLogs(): Collection
    {
        $linked = $this->applications()->pluck('application.id');

        return $this->logs()->filter(fn (EmailLog $log): bool => $log->application_id === null || ! $linked->contains($log->application_id))->values();
    }

    /**
     * For each queued email, a short note on when it is tried next, read
     * from its job in the queue.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function retryNotes(): array
    {
        $notes = [];

        foreach ($this->logs()->where('status', EmailLogStatus::Queued) as $log) {
            $notes[$log->id] = $this->retryNote($log);
        }

        return $notes;
    }

    public function delete(string $id): void
    {
        $log = EmailLog::query()->where('user_id', $this->student->user_id)->findOrFail($id);

        $this->authorize('delete', $log);

        $log->delete();

        activity()->causedBy(Auth::user())->withProperties(['recipient' => $log->recipient_email])->log('email log entry deleted');

    }

    #[Computed]
    public function isSuperAdmin(): bool
    {
        return Auth::user()->hasRole(RoleName::SuperAdmin->value);
    }

    public function render(): View
    {
        return view('livewire.admin.email-log.show');
    }

    private function retryNote(EmailLog $log): string
    {
        if ($log->job_uuid === null) {
            return __('Waiting to be sent.');
        }

        $job = DB::table('jobs')
            ->where('payload', 'like', '%"uuid":"'.$log->job_uuid.'"%')
            ->first(['available_at', 'reserved_at']);

        if ($job === null) {
            return DB::table('failed_jobs')->where('uuid', $log->job_uuid)->exists()
                ? __('The queue gave up on this email.')
                : __('Waiting for the queue worker.');
        }

        if ($job->reserved_at !== null) {
            return __('Being sent now.');
        }

        $availableAt = Carbon::createFromTimestamp((int) $job->available_at, config('app.timezone'));

        if ($availableAt->isFuture()) {
            return __('Next retry in :time (:clock).', [
                'time' => $availableAt->diffForHumans(['syntax' => Carbon::DIFF_ABSOLUTE, 'parts' => 1]),
                'clock' => $availableAt->format('g:i A'),
            ]);
        }

        return __('Due now, waiting for the queue worker.');
    }
}
