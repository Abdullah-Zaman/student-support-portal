<?php

namespace App\Enums;

/**
 * Where an email stands: waiting to be handed to the mail transport, sent,
 * or failed for good.
 */
enum EmailLogStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Sent => 'Sent',
            self::Failed => 'Failed',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Queued => 'amber',
            self::Sent => 'green',
            self::Failed => 'red',
        };
    }
}
