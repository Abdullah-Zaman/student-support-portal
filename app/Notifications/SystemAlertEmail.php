<?php

namespace App\Notifications;

use App\Support\BrandedMailMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email to the Super Admin about system alerts: urgent alerts, a daily
 * warning, or the 8 PM summary. It carries only the alert type, the
 * sanitized summary and counts, never student data, passwords or tokens.
 * Sent straight away, not through the queue, because a stuck queue is one
 * of the things it has to report.
 */
class SystemAlertEmail extends Notification
{
    /**
     * @param  'urgent'|'warning'|'summary'|'regression'  $kind
     * @param  list<array{label: string, summary: string, occurrences: int, critical: bool}>  $alerts
     * @param  int  $resolvedCount  alerts that cleared since the last summary (summary only)
     */
    public function __construct(public string $kind, public array $alerts, public int $resolvedCount = 0) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->alerts);

        [$subject, $intro] = match ($this->kind) {
            'urgent' => [trans_choice('{1} Urgent: 1 critical alert|[2,*] Urgent: :count critical alerts', $count), __('The portal needs attention now.')],
            'warning' => [trans_choice('{1} Warning: 1 alert|[2,*] Warning: :count alerts', $count), __('The portal has raised a warning.')],
            'regression' => [__('An issue marked as fixed happened again'), __('An issue that was marked as fixed has happened again.')],
            default => [__('Daily summary: :count open alert(s)', ['count' => $count]), __('Here is what is open as of this evening.')],
        };

        $message = (new MailMessage)->greeting(__('Hello,'))->line($intro);

        foreach ($this->alerts as $alert) {
            $message->line(($alert['critical'] ? __('CRITICAL') : __('Warning')).' - '.__($alert['label']).': '.$alert['summary'].($alert['occurrences'] > 1 ? ' ('.__('seen :count times', ['count' => $alert['occurrences']]).')' : ''));
        }

        if ($this->kind === 'summary' && $this->resolvedCount > 0) {
            $message->line(__(':count alert(s) cleared on their own or were resolved since yesterday.', ['count' => $this->resolvedCount]));
        }

        $message->action(__('Open the Super Admin dashboard'), route('super-admin.dashboard'));

        return BrandedMailMessage::finalize($message, $subject);
    }
}
