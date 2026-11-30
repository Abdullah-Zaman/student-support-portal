<?php

namespace App\Support\Mail;

use App\Models\StudentMailSender;
use App\Support\Gmail\GmailNotConnected;
use App\Support\Gmail\GmailSender;
use App\Support\Gmail\GmailTemporarilyUnavailable;
use Illuminate\Http\Client\RequestException;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Sends one email through the department's pool of Gmail sender accounts.
 * There is deliberately no fallback to the .env mailer. An account Google
 * refuses is marked for reconnect, an account Google says is full is
 * marked as used up, and the next account is tried; when none is left the
 * email is not lost but reported as unavailable.
 *
 * When $departmentId is null (a staff notification or system alert with
 * no department header), the pool picks any active sender across all
 * departments.
 */
class StudentEmailDelivery
{
    public function __construct(private StudentMailSenderPool $pool, private GmailSender $gmail) {}

    /**
     * Temporary Gmail trouble (RequestException, ConnectionException) is
     * rethrown so the caller can retry.
     *
     * @throws NoStudentMailSender when no account can send right now
     */
    public function deliver(Email $email, ?int $departmentId): StudentMailSender
    {
        $tried = [];

        while (($sender = $this->pool->reserve($departmentId, $tried)) !== null) {
            $tried[] = $sender->id;

            try {
                $this->gmail->sendFromSenderAccount($sender, $email);

                return $sender;
            } catch (GmailNotConnected|GmailTemporarilyUnavailable) {
                $this->pool->release($sender);
            } catch (RequestException $exception) {
                if ($this->isLimitReached($exception)) {
                    $this->pool->exhaust($sender);

                    continue;
                }

                $this->pool->release($sender);

                throw $exception;
            } catch (Throwable $exception) {
                $this->pool->release($sender);

                throw $exception;
            }
        }

        throw $this->pool->unavailable($departmentId);
    }

    private function isLimitReached(RequestException $exception): bool
    {
        $reason = (string) $exception->response->json('error.errors.0.reason');

        return in_array($reason, ['rateLimitExceeded', 'userRateLimitExceeded', 'dailyLimitExceeded'], true);
    }
}
