<?php

namespace App\Notifications;

use App\Concerns\RetriesQueuedDelivery;
use App\Enums\StudentEmailType;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\BrandedMailMessage;
use App\Support\Mail\StudentMail;
use App\Support\StudentEmailSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a student what staff decided about their ID card: a database
 * notification and a queued email (database only for a suspended account).
 */
class StudentVerificationReviewed extends Notification implements ShouldQueue
{
    use Queueable;
    use RetriesQueuedDelivery;

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const APPROVED_WITHOUT_CARD = 'approved_without_card';

    public function __construct(public string $outcome, public ?string $reason = null) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        if ($notifiable->status === UserStatus::Suspended || ! StudentEmailSettings::allowsEmail($notifiable, StudentEmailType::IdCardReviewed)) {
            return ['database'];
        }

        return ['database', 'mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line($this->message());

        if ($this->outcome === self::REJECTED && filled($this->reason)) {
            $message->line(__('Reason: :reason', ['reason' => $this->reason]));
        }

        $message->action(
            $this->outcome === self::REJECTED ? __('Upload your card again') : __('Open the portal'),
            route($this->outcome === self::REJECTED ? 'student.onboarding' : 'dashboard'),
        );

        return StudentMail::route(BrandedMailMessage::finalize($message, __('Your ID card check')), $notifiable);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(User $notifiable): array
    {
        return [
            'outcome' => $this->outcome,
            'message' => $this->message(),
            'admin_message' => $this->outcome === self::REJECTED ? $this->reason : null,
            'url' => route($this->outcome === self::REJECTED ? 'student.onboarding' : 'dashboard'),
        ];
    }

    private function message(): string
    {
        return match ($this->outcome) {
            self::APPROVED => __('Your ID card has been approved.'),
            self::APPROVED_WITHOUT_CARD => __('The department has verified your identity. You do not need to upload a card.'),
            default => __('Your ID card was not accepted. Please upload it again.'),
        };
    }
}
