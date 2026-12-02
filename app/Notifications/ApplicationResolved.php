<?php

namespace App\Notifications;

use App\Enums\StudentEmailType;
use App\Models\Application;

class ApplicationResolved extends ApplicationStudentNotification
{
    public function emailType(): StudentEmailType
    {
        return StudentEmailType::Resolved;
    }

    public function __construct(Application $application, public string $resolutionNote)
    {
        parent::__construct($application);
    }

    protected function statusTone(): string
    {
        return 'green';
    }

    protected function statusLabel(): string
    {
        return __('Resolved');
    }

    protected function message(): string
    {
        return __(':number has been resolved.', ['number' => $this->application->application_no]);
    }

    protected function extraLines(): array
    {
        return [__('Resolution note: :note', ['note' => $this->resolutionNote])];
    }
}
