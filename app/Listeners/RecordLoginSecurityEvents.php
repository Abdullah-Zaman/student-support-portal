<?php

namespace App\Listeners;

use App\Support\Monitoring\SecurityEvents;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Throwable;

/**
 * Feeds failed logins and login lockouts into the security alert counters.
 */
class RecordLoginSecurityEvents
{
    public function handleFailed(Failed $event): void
    {
        $this->record();
    }

    public function handleLockout(Lockout $event): void
    {
        $this->record();
    }

    private function record(): void
    {
        try {
            SecurityEvents::failedLogin(request()->ip());
        } catch (Throwable) {
            // Never let monitoring break a login.
        }
    }
}
