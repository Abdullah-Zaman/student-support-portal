<?php

namespace App\Notifications;

use App\Enums\StudentEmailType;
use App\Models\Application;

class ApplicationRejected extends ApplicationStudentNotification
{
    public function emailType(): StudentEmailType
    {
        return StudentEmailType::Rejected;
    }

    public function __construct(Application $application, public string $rejectionReason)
    {
        parent::__construct($application);
    }

    protected function statusTone(): string
    {
        return 'red';
    }

    protected function statusLabel(): string
    {
        return __('Rejected');
    }

    protected function message(): string
    {
        return __(':number has been rejected.', ['number' => $this->application->application_no]);
    }

    protected function extraLines(): array
    {
        return [__('Reason: :reason', ['reason' => $this->rejectionReason])];
    }
}
