<?php

namespace App\Support\Mailbox;

use App\Models\User;

/**
 * Writes mailbox actions to the audit log. Only Gmail IDs and plain
 * counts are ever recorded: never a subject, body, address or file name.
 */
class MailboxAudit
{
    /**
     * @param  array<string, mixed>  $ids  Gmail message, thread or draft IDs (and flags)
     */
    public static function record(User $user, string $event, array $ids = []): void
    {
        $safe = [];

        foreach ($ids as $key => $value) {
            if (is_bool($value) || is_int($value) || (is_string($value) && preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $value) === 1)) {
                $safe[$key] = $value;
            }
        }

        activity('mailbox')->causedBy($user)->withProperties($safe)->log('mailbox '.$event);
    }
}
