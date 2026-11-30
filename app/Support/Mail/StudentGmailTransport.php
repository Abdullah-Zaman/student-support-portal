<?php

namespace App\Support\Mail;

use App\Jobs\DeliverStudentEmail;
use LogicException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;

/**
 * The "student_gmail" mailer: hands every outgoing email to the
 * department's Gmail sender pool instead of any SMTP server. The
 * department comes from the X-Portal-Department header set by
 * StudentMail, which is removed before sending. When no header is
 * present the pool picks any active sender across all departments,
 * so staff notifications and system alerts also go through Gmail.
 * When no account can send, the email is kept in a delayed job and
 * the Admin is told in the bell.
 */
class StudentGmailTransport extends AbstractTransport
{
    public const DEPARTMENT_HEADER = 'X-Portal-Department';

    protected function doSend(SentMessage $message): void
    {
        $email = $message->getOriginalMessage();

        if (! $email instanceof Email) {
            throw new LogicException('Portal emails must be Symfony Email messages.');
        }

        $header = $email->getHeaders()->get(self::DEPARTMENT_HEADER)?->getBodyAsString();
        $email->getHeaders()->remove(self::DEPARTMENT_HEADER);
        $departmentId = $header !== null && $header !== '' && $header !== '0' ? (int) $header : null;

        try {
            app(StudentEmailDelivery::class)->deliver($email, $departmentId);
        } catch (NoStudentMailSender $exception) {
            DeliverStudentEmail::dispatchLater($email, $departmentId, $exception);
        }
    }

    public function __toString(): string
    {
        return 'student-gmail://';
    }
}
