<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case InfoRequired = 'info_required';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Closed = 'closed';
    case Rejected = 'rejected';

    /**
     * Closed, resolved and rejected: the application's work is done.
     */
    public function isFinished(): bool
    {
        return in_array($this, self::finished(), true);
    }

    /**
     * @return list<self>
     */
    public static function finished(): array
    {
        return [self::Resolved, self::Closed, self::Rejected];
    }
}
