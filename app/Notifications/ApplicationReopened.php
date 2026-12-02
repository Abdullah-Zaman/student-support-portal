<?php

namespace App\Notifications;

use App\Enums\StudentEmailType;
use App\Models\Application;

class ApplicationReopened extends ApplicationStudentNotification
{
    public function emailType(): StudentEmailType
    {
        return StudentEmailType::Reopened;
    }

    public function __construct(Application $application, public ?string $body = null)
    {
        parent::__construct($application);
    }

    protected function statusTone(): string
    {
        return 'amber';
    }

    protected function statusLabel(): string
    {
        return __('Under Review');
    }

    protected function message(): string
    {
        return __(':number has been reopened and is under review again.', ['number' => $this->application->application_no]);
    }

    protected function adminMessage(): ?string
    {
        return $this->body;
    }
}
