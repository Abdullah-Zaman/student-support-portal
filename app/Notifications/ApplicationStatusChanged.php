<?php

namespace App\Notifications;

use App\Enums\ApplicationStatus;
use App\Enums\StudentEmailType;
use App\Models\Application;
use Illuminate\Support\Str;

class ApplicationStatusChanged extends ApplicationStudentNotification
{
    public function emailType(): StudentEmailType
    {
        return StudentEmailType::StatusChanged;
    }

    public function __construct(Application $application, public ApplicationStatus $to)
    {
        parent::__construct($application);
    }

    protected function statusTone(): string
    {
        return match ($this->to) {
            ApplicationStatus::UnderReview, ApplicationStatus::InfoRequired => 'amber',
            ApplicationStatus::InProgress => 'purple',
            ApplicationStatus::Resolved => 'green',
            ApplicationStatus::Rejected => 'red',
            default => 'gray',
        };
    }

    protected function statusLabel(): string
    {
        return Str::headline($this->to->value);
    }

    protected function message(): string
    {
        return __(':number is now :status.', [
            'number' => $this->application->application_no,
            'status' => Str::headline($this->to->value),
        ]);
    }
}
