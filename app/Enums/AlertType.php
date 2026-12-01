<?php

namespace App\Enums;

/**
 * Everything the monitoring can raise. A "checked" type is re-evaluated by
 * the five-minute checks, which resolve it when the condition clears; every
 * other type is an event stream that resolves itself after a quiet period.
 * A "summary only" type is never emailed on its own, only listed in the
 * 8 PM daily summary.
 */
enum AlertType: string
{
    case ServerError = 'server_error';
    case FailedJob = 'failed_job';
    case EmailFailures = 'email_failures';
    case StaffGmailSendFailed = 'staff_gmail_send_failed';
    case GmailBroken = 'gmail_broken';
    case GmailTokenExpiring = 'gmail_token_expiring';
    case GmailPaused = 'gmail_paused';
    case SupportOpen = 'support_open';
    case JsError = 'js_error';
    case LivewireError = 'livewire_error';
    case CspViolation = 'csp_violation';
    case FailedLogins = 'failed_logins';
    case RateLimited = 'rate_limited';
    case RepeatedForbidden = 'repeated_forbidden';
    case MailboxSendSpike = 'mailbox_send_spike';
    case InsightsRebuild = 'insights_rebuild';
    case Scheduler = 'scheduler';
    case Disk = 'disk';
    case SenderQuota = 'sender_quota';
    case QueueAge = 'queue_age';
    case SlowPages = 'slow_pages';
    case ErrorRate = 'error_rate';
    case Backup = 'backup';

    public function label(): string
    {
        return match ($this) {
            self::ServerError => 'Server error (500)',
            self::FailedJob => 'Failed queue job',
            self::EmailFailures => 'Emails failing',
            self::StaffGmailSendFailed => 'Staff Gmail send failed',
            self::GmailBroken => 'Gmail connection broken',
            self::GmailTokenExpiring => 'Gmail connection about to expire',
            self::GmailPaused => 'Gmail calls paused',
            self::SupportOpen => 'Open Help & Support requests',
            self::JsError => 'Browser JavaScript error',
            self::LivewireError => 'Livewire request error',
            self::CspViolation => 'CSP violation report',
            self::FailedLogins => 'Repeated failed logins',
            self::RateLimited => 'Rate limit hits',
            self::RepeatedForbidden => 'Repeated 403 responses',
            self::MailboxSendSpike => 'Unusual mailbox sending',
            self::InsightsRebuild => 'Nightly Insights rebuild',
            self::Scheduler => 'Scheduler',
            self::Disk => 'Disk usage',
            self::SenderQuota => 'Student sender daily quota',
            self::QueueAge => 'Queue backlog',
            self::SlowPages => 'Slow pages',
            self::ErrorRate => 'Error rate',
            self::Backup => 'Backup',
        };
    }

    public function isChecked(): bool
    {
        return in_array($this, [
            self::GmailBroken, self::GmailTokenExpiring, self::SupportOpen, self::Scheduler,
            self::Disk, self::SenderQuota, self::QueueAge, self::SlowPages, self::ErrorRate,
        ], true);
    }

    /**
     * Event alerts resolve themselves once they have not been seen for the
     * quiet period (server, browser, CSP and security events).
     */
    public function isQuietResolving(): bool
    {
        return in_array($this, [
            self::ServerError, self::JsError, self::LivewireError, self::CspViolation,
            self::FailedLogins, self::RateLimited, self::RepeatedForbidden, self::MailboxSendSpike,
        ], true);
    }

    public function isSummaryOnly(): bool
    {
        return in_array($this, [
            self::CspViolation, self::InsightsRebuild, self::SupportOpen,
            self::JsError, self::LivewireError,
        ], true);
    }

    /**
     * The filter group on the System health page, or null for a type that
     * only appears unfiltered.
     */
    public function group(): ?string
    {
        return match ($this) {
            self::ServerError, self::FailedJob, self::JsError, self::LivewireError, self::ErrorRate, self::SlowPages => 'errors',
            self::EmailFailures, self::SenderQuota => 'emails',
            self::FailedLogins, self::RateLimited, self::RepeatedForbidden, self::MailboxSendSpike => 'security',
            self::StaffGmailSendFailed, self::GmailBroken, self::GmailTokenExpiring, self::GmailPaused => 'gmail',
            self::Scheduler, self::QueueAge, self::Disk => 'scheduler',
            self::CspViolation => 'csp',
            self::InsightsRebuild => 'insights',
            self::Backup => 'backup',
            self::SupportOpen => null,
        };
    }
}
