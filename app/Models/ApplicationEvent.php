<?php

namespace App\Models;

use App\Enums\ApplicationEventType;
use App\Enums\ForwardTarget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property ApplicationEventType $event_type
 * @property array<string, mixed>|null $meta
 */
class ApplicationEvent extends Model
{
    const UPDATED_AT = null;

    protected $fillable = [
        'application_id',
        'user_id',
        'event_type',
        'from_value',
        'to_value',
        'meta',
        'visible_to_student',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => ApplicationEventType::class,
            'meta' => 'array',
            'visible_to_student' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A short, human-readable description for activity feeds (e.g. the
     * student dashboard's "Latest updates" panel).
     */
    public function description(): string
    {
        $applicationNo = $this->application->application_no;

        return match ($this->event_type) {
            ApplicationEventType::Submitted => __(':number was submitted.', ['number' => $applicationNo]),
            ApplicationEventType::StatusChanged => __(':number moved to :status.', ['number' => $applicationNo, 'status' => Str::headline((string) $this->to_value)]),
            ApplicationEventType::PriorityChanged => __('The priority on :number was updated.', ['number' => $applicationNo]),
            ApplicationEventType::MessageSent => __('The Admin Office sent a message on :number.', ['number' => $applicationNo]),
            ApplicationEventType::InfoRequested => __('The Admin Office requested more information on :number.', ['number' => $applicationNo]),
            ApplicationEventType::DocumentRequested => __('The Admin Office requested a document on :number.', ['number' => $applicationNo]),
            ApplicationEventType::StudentResponded => __('You responded on :number.', ['number' => $applicationNo]),
            ApplicationEventType::AttachmentUploaded => __('A file was uploaded on :number.', ['number' => $applicationNo]),
            ApplicationEventType::Resolved => __(':number was marked resolved.', ['number' => $applicationNo]),
            ApplicationEventType::Closed => __(':number was closed.', ['number' => $applicationNo]),
            ApplicationEventType::Rejected => __(':number was rejected.', ['number' => $applicationNo]),
            ApplicationEventType::Forwarded => __(':number was forwarded to :target for review.', ['number' => $applicationNo, 'target' => $this->forwardTargetLabel()]),
            ApplicationEventType::Reopened => __(':number was reopened.', ['number' => $applicationNo]),
        };
    }

    /**
     * A human-readable description for a single application's own timeline,
     * where naming the application again on every row is just noise.
     */
    public function timelineDescription(bool $forStaff = false): string
    {
        return match ($this->event_type) {
            ApplicationEventType::Submitted => __('Application submitted.'),
            ApplicationEventType::StatusChanged => __('Status changed from :from to :to.', [
                'from' => self::humanizeValue((string) $this->from_value),
                'to' => self::humanizeValue((string) $this->to_value),
            ]),
            ApplicationEventType::PriorityChanged => __('Priority changed from :from to :to.', [
                'from' => self::humanizeValue((string) $this->from_value),
                'to' => self::humanizeValue((string) $this->to_value),
            ]),
            ApplicationEventType::MessageSent => __('The Admin Office sent a message.'),
            ApplicationEventType::InfoRequested => __('The Admin Office requested more information.'),
            ApplicationEventType::DocumentRequested => __('The Admin Office requested a document.'),
            ApplicationEventType::StudentResponded => __('The student responded.'),
            ApplicationEventType::AttachmentUploaded => __('A file was uploaded.'),
            ApplicationEventType::Resolved => __('Application resolved.'),
            ApplicationEventType::Closed => __('Application closed.'),
            ApplicationEventType::Rejected => __('Application rejected.'),
            ApplicationEventType::Forwarded => __('Forwarded to :target.', ['target' => $this->forwardTargetLabel($forStaff)]),
            ApplicationEventType::Reopened => $forStaff
                ? __('Application reopened (was :from).', ['from' => self::humanizeValue((string) $this->from_value)])
                : __('Application reopened and under review again.'),
        };
    }

    /**
     * The destinations of a Forwarded event, e.g. "HOD, Dean and Registrar".
     * Only destinations are ever shown, never the note, remarks or email
     * addresses. A student-visible event leaves out the Admin Officer and
     * offices unless staff are reading it.
     */
    private function forwardTargetLabel(bool $forStaff = false): string
    {
        $forStudent = ! $forStaff && $this->visible_to_student;
        $offices = $forStudent ? array_values(array_filter((array) ($this->meta['offices'] ?? []), 'is_string')) : [];

        $labels = collect(explode(',', (string) $this->to_value))
            ->map(fn (string $value) => ForwardTarget::tryFrom($value))
            ->filter()
            ->unique()
            ->when(
                $forStudent,
                fn ($targets) => $targets->reject(fn (ForwardTarget $target) => $target === ForwardTarget::AdminOfficer
                    || ($target === ForwardTarget::Office && $offices !== [])),
            )
            ->map(fn (ForwardTarget $target) => $target->label())
            ->merge($offices)
            ->values();

        if ($labels->isEmpty()) {
            return self::humanizeValue((string) $this->to_value);
        }

        $list = $labels->count() === 1
            ? $labels->first()
            : $labels->slice(0, -1)->join(', ').' '.__('and').' '.$labels->last();

        return $offices === [] ? __('the :target', ['target' => $list]) : $list;
    }

    /**
     * "under_review" -> "Under review", "urgent" -> "Urgent".
     */
    private static function humanizeValue(string $value): string
    {
        return Str::of($value)->replace('_', ' ')->lower()->ucfirst()->toString();
    }
}
