<?php

namespace App\Enums;

/**
 * The kinds of email a student gets today, each of which the Admin
 * Officer can switch off for their department. Timetable publishing is
 * bell-only and is deliberately not listed.
 */
enum StudentEmailType: string
{
    case ApplicationSubmitted = 'application_submitted';
    case StatusChanged = 'status_changed';
    case AdminMessage = 'admin_message';
    case InfoRequested = 'info_requested';
    case Resolved = 'resolved';
    case Closed = 'closed';
    case Rejected = 'rejected';
    case Reopened = 'reopened';
    case IdCardReviewed = 'id_card_reviewed';
    case Announcement = 'announcement';

    public function label(): string
    {
        return match ($this) {
            self::ApplicationSubmitted => __('Application submitted'),
            self::StatusChanged => __('Status changed'),
            self::AdminMessage => __('Message from the Admin Office'),
            self::InfoRequested => __('Information or document requested'),
            self::Resolved => __('Application resolved'),
            self::Closed => __('Application closed'),
            self::Rejected => __('Application rejected'),
            self::Reopened => __('Application reopened'),
            self::IdCardReviewed => __('ID card check result'),
            self::Announcement => __('New announcement'),
        };
    }
}
