<?php

namespace App\Support\Mail;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Symfony\Component\Mime\Email;

/**
 * Routes a student email through the Gmail sender pool of the student's
 * department.
 */
class StudentMail
{
    public const MAILER = 'student_gmail';

    public static function route(MailMessage $message, User $student): MailMessage
    {
        return $message
            ->mailer((string) config('mail.student_mailer', self::MAILER))
            ->withSymfonyMessage(function (Email $email) use ($student): void {
                $email->getHeaders()->addTextHeader(StudentGmailTransport::DEPARTMENT_HEADER, (string) $student->department_id);
            });
    }
}
