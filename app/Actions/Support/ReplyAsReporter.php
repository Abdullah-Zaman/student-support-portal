<?php

namespace App\Actions\Support;

use App\Enums\RoleName;
use App\Models\SupportRequest;
use App\Models\SupportRequestMessage;
use App\Models\User;
use App\Notifications\SupportRequestReplied;
use Illuminate\Support\Facades\Notification;

/**
 * A staff member's reply on their own support request. Logged (metadata
 * only) and shown to the Super Admins in the bell, the sidebar badge and
 * the dashboard popup. The caller authorizes and validates first.
 */
class ReplyAsReporter
{
    public function handle(SupportRequest $supportRequest, User $reporter, string $body): SupportRequestMessage
    {
        $message = $supportRequest->messages()->create(['sender_id' => $reporter->id, 'body' => trim($body)]);

        activity()
            ->causedBy($reporter)
            ->performedOn($supportRequest)
            ->log('support request reporter replied');

        Notification::send(User::query()->role(RoleName::SuperAdmin->value)->get(), new SupportRequestReplied($supportRequest));

        return $message;
    }
}
