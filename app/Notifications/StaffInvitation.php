<?php

namespace App\Notifications;

use App\Concerns\RetriesQueuedDelivery;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * The welcome email for a new staff account: either a one-time link to set
 * a password, or (null token) a sign-in button when the Super Admin already
 * chose the password. It never contains a password.
 */
class StaffInvitation extends Notification implements ShouldQueue
{
    use Queueable;
    use RetriesQueuedDelivery;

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
        $firstName = Str::of($notifiable->name)->trim()->before(' ')->toString();

        $message = (new MailMessage)
            ->subject(__('Welcome to SE Student Support Portal'))
            ->greeting(__('Hi :name,', ['name' => $firstName]))
            ->line(__('Your account has been created on the SE Student Support Portal.'));

        if ($this->token === null) {
            $message->line(__('Sign in with your email and the password shared by your administrator.'))
                ->action(__('Sign in'), route('login'));
        } else {
            $message->line(__('Set your password to get started.'))
                ->action(__('Set Password'), route('staff-invitation.show', ['token' => $this->token]));
        }

        $message->viewData['hideLinkFallback'] = true;

        return $message->salutation(__('Superior University — Software Engineering Department'));
    }
}
