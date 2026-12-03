<?php

namespace App\Notifications;

use App\Actions\Staff\InviteStaff;
use App\Concerns\RetriesQueuedDelivery;
use App\Models\User;
use App\Support\BrandedMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The invitation email: a one-time link to set a password. It never
 * contains a password.
 */
class StaffInvitation extends Notification implements ShouldQueue
{
    use Queueable;
    use RetriesQueuedDelivery;

    /**
     * A null token means the Super Admin already set a password.
     */
    public function __construct(public ?string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        if ($this->token === null) {
            $message = (new MailMessage)
                ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
                ->line(__('An account has been created for you on the SE Department Student Support Portal.'))
                ->line(__('A password has already been set for you by the administrator. Ask them for it, then sign in with this email address. You can change it later from your security settings.'))
                ->action(__('Sign in'), route('login'))
                ->line(__('You can also sign in with "Continue with Google" using this email address.'));

            return BrandedMailMessage::finalize($message, __('Sign in'));
        }

        $message = (new MailMessage)
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('You have been invited to the SE Department Student Support Portal.'))
            ->line(__('Use the button below to set your own password. The link works once and expires in :hours hours.', ['hours' => InviteStaff::VALID_HOURS]))
            ->action(__('Set your password'), route('staff-invitation.show', ['token' => $this->token]))
            ->line(__('You can also sign in with "Continue with Google" using this email address.'));

        return BrandedMailMessage::finalize($message, __('Set your password'));
    }
}
