<?php

namespace App\Notifications;

use App\Enums\StudentEmailType;
use App\Models\Application;

class AdminMessageReceived extends ApplicationStudentNotification
{
    public function emailType(): StudentEmailType
    {
        return StudentEmailType::AdminMessage;
    }

    public function __construct(Application $application, public string $body)
    {
        parent::__construct($application);
    }

    protected function statusTone(): string
    {
        return 'blue';
    }

    protected function statusLabel(): string
    {
        return __('New Message');
    }

    protected function message(): string
    {
        return __('The Admin Office sent you a message on :number.', [
            'number' => $this->application->application_no,
        ]);
    }

    protected function adminMessage(): ?string
    {
        return $this->body;
    }
}
