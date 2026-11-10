<?php

namespace App\Jobs;

use App\Actions\Forwarding\ForwardApplication;
use App\Enums\ApplicationEventType;
use App\Enums\ApplicationPriority;
use App\Enums\ApplicationStatus;
use App\Enums\MessageType;
use App\Models\Application;
use App\Models\ApplicationEvent;
use App\Models\User;
use App\Notifications\ApplicationStatusChanged;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Runs one bulk action (status, priority or forward) chosen by an Admin
 * Officer on up to MAX_APPLICATIONS applications. Each application is
 * authorized and handled on its own, so one failure never stops the rest;
 * every change writes its normal event plus one audit log entry. A forward
 * is one separate email thread per application, keyed by batch and
 * application so a repeated run never forwards twice. The counts are left
 * in the cache for the list to show as a toast.
 */
class RunBulkApplicationAction implements ShouldQueue
{
    use Queueable;

    public const MAX_APPLICATIONS = 50;

    public const ACTION_STATUS = 'status';

    public const ACTION_PRIORITY = 'priority';

    public const ACTION_FORWARD = 'forward';

    /** Statuses an Admin Officer may set in bulk: never resolved, closed or rejected. */
    public const SELECTABLE_STATUSES = ['submitted', 'under_review', 'info_required', 'in_progress'];

    public int $tries = 1;

    /**
     * @param  array<int, int>  $applicationIds
     * @param  string  $value  the status or priority value, or the recipient token for a forward
     */
    public function __construct(
        public int $userId,
        public string $batchId,
        public string $action,
        public array $applicationIds,
        public string $value,
        public ?string $note = null,
    ) {}

    public static function resultKey(int $userId, string $batchId): string
    {
        return 'bulk-result:'.$userId.':'.$batchId;
    }

    public function handle(ForwardApplication $forwardApplication): void
    {
        $user = User::query()->find($this->userId);
        $succeeded = 0;
        $failed = count($this->applicationIds);

        if ($user !== null) {
            $applications = Application::query()->withoutGlobalScopes()->with(['student.user', 'department'])->whereKey(array_slice($this->applicationIds, 0, self::MAX_APPLICATIONS))->get();
            $failed -= $applications->count();

            foreach ($applications as $application) {
                try {
                    $this->handleOne($forwardApplication, $user, $application) ? $succeeded++ : $failed++;
                } catch (Throwable) {
                    $failed++;
                }
            }
        }

        $this->storeResult($succeeded, $failed);
    }

    public function failed(Throwable $exception): void
    {
        $this->storeResult(0, count($this->applicationIds));
    }

    private function storeResult(int $succeeded, int $failed): void
    {
        Cache::put(self::resultKey($this->userId, $this->batchId), [
            'action' => $this->action,
            'succeeded' => $succeeded,
            'failed' => $failed,
        ], now()->addHour());
    }

    private function handleOne(ForwardApplication $forwardApplication, User $user, Application $application): bool
    {
        $gate = Gate::forUser($user);

        return match ($this->action) {
            self::ACTION_STATUS => $gate->allows('updateStatus', $application) && $this->changeStatus($user, $application),
            self::ACTION_PRIORITY => $gate->allows('updatePriority', $application) && $this->changePriority($user, $application),
            self::ACTION_FORWARD => $this->forward($forwardApplication, $user, $application),
            default => false,
        };
    }

    private function isLocked(Application $application): bool
    {
        return in_array($application->status, [ApplicationStatus::Resolved, ApplicationStatus::Closed, ApplicationStatus::Rejected], true);
    }

    private function changeStatus(User $user, Application $application): bool
    {
        if ($this->isLocked($application) || ! in_array($this->value, self::SELECTABLE_STATUSES, true)) {
            return false;
        }

        if ($application->status->value === $this->value) {
            return true;
        }

        $from = $application->status->value;

        $application->messages()
            ->whereIn('type', [MessageType::InfoRequest->value, MessageType::DocumentRequest->value])
            ->whereNull('responded_at')
            ->whereNull('cancelled_at')
            ->update(['cancelled_at' => now()]);

        $this->updateWithoutAutomaticLog($application, ['status' => $this->value]);

        ApplicationEvent::create([
            'application_id' => $application->id,
            'user_id' => $user->id,
            'event_type' => ApplicationEventType::StatusChanged,
            'from_value' => $from,
            'to_value' => $this->value,
            'visible_to_student' => true,
        ]);

        $this->audit($user, $application, 'bulk status change', ['from' => $from, 'to' => $this->value]);
        $application->student->user->notify(new ApplicationStatusChanged($application, $application->status));

        return true;
    }

    private function changePriority(User $user, Application $application): bool
    {
        if ($this->isLocked($application) || ApplicationPriority::tryFrom($this->value) === null) {
            return false;
        }

        if ($application->priority->value === $this->value) {
            return true;
        }

        $from = $application->priority->value;

        $this->updateWithoutAutomaticLog($application, ['priority' => $this->value]);

        ApplicationEvent::create([
            'application_id' => $application->id,
            'user_id' => $user->id,
            'event_type' => ApplicationEventType::PriorityChanged,
            'from_value' => $from,
            'to_value' => $this->value,
            'visible_to_student' => false,
        ]);

        $this->audit($user, $application, 'bulk priority change', ['from' => $from, 'to' => $this->value]);

        return true;
    }

    private function forward(ForwardApplication $forwardApplication, User $user, Application $application): bool
    {
        $recipients = ForwardApplication::recipientsFromTokens([$this->value]);

        if (! Gate::forUser($user)->allows('forward', [$application, $recipients[0]['target']])) {
            return false;
        }

        $forwardApplication->handleMany($application, $user, $recipients, $this->note, 'bulk-'.$this->batchId.'-'.$application->id);

        $this->audit($user, $application, 'bulk forward', ['recipient' => $this->value]);

        return true;
    }

    /**
     * The queue has no signed-in user, so the model's automatic log would
     * have no causer; the explicit audit entry replaces it.
     *
     * @param  array<string, string>  $attributes
     */
    private function updateWithoutAutomaticLog(Application $application, array $attributes): void
    {
        $application->disableLogging();
        $application->update($attributes);
        $application->enableLogging();
    }

    /**
     * @param  array<string, string>  $properties
     */
    private function audit(User $user, Application $application, string $description, array $properties): void
    {
        activity()
            ->causedBy($user)
            ->performedOn($application)
            ->withProperties([...$properties, 'batch' => $this->batchId])
            ->log($description);
    }
}
