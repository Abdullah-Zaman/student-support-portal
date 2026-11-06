<?php

namespace App\Support\Mailbox;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A generous per-user cap on mailbox actions, so a runaway page or script
 * cannot burn the shared Gmail quota. Normal use never gets near it.
 */
class ActionThrottle
{
    public static function hit(User $user): void
    {
        $key = 'mailbox-actions:'.$user->id;

        abort_if(RateLimiter::tooManyAttempts($key, (int) config('mailbox.throttle.actions_per_minute')), 429, __('Too many actions. Wait a moment.'));

        RateLimiter::hit($key, 60);
    }
}
