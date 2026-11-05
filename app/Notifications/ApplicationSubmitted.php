<?php

namespace App\Notifications;

use App\Enums\StudentEmailType;

class ApplicationSubmitted extends ApplicationStudentNotification
{
    public function emailType(): StudentEmailType
    {
        return StudentEmailType::ApplicationSubmitted;
    }

    protected function subject(): string
    {
        return __('Application submitted');
    }

    protected function message(): string
    {
        return __(':number has been submitted and is now awaiting review.', [
            'number' => $this->application->application_no,
        ]);
    }
}
