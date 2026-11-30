<?php

namespace App\Actions\Google;

use App\Actions\Forwarding\ForwardApplication;
use App\Enums\CorrespondenceEmailStatus;
use App\Enums\CorrespondenceParty;
use App\Enums\CorrespondenceType;
use App\Models\Application;
use App\Models\CorrespondenceConversation;
use App\Models\CorrespondenceMailboxThread;
use App\Models\CorrespondenceMessage;
use App\Models\GoogleAccount;
use App\Models\User;
use App\Notifications\CorrespondenceReplyImported;
use App\Support\Gmail\GmailMailbox;
use App\Support\Gmail\GmailMessageParser;
use App\Support\Gmail\GmailNotConnected;
use App\Support\Gmail\ParsedEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Imports replies from one staff member's own Gmail (read-only) into the
 * correspondence thread of the right application. Only these mailbox
 * threads are ever read: threads of portal emails the member sent or
 * received (by stored Gmail thread id or RFC Message-ID), and messages of
 * the last 30 days whose subject contains an application number.
 *
 * An email is imported once for the whole portal (deduplicated by its
 * RFC Message-ID) and is readable only by the portal staff who were its
 * sender, To or CC and may view the application: never a student, the
 * Super Admin or any other staff member. Mail the portal sent itself is
 * never imported again.
 */
class SyncGmailReplies
{
    private const APPLICATION_NUMBER_PATTERN = '/\b[A-Z]{1,10}-\d{4}-\d{6}\b/';

    public function __construct(private GmailMailbox $mailbox, private GmailMessageParser $parser) {}

    /**
     * Sync the mailbox, or only the threads of one application (the
     * manual "Refresh now"). The result is only counts and a status: ok,
     * needs_reconnect, missing_scope or failed.
     *
     * @return array{status: string, threads: int, imported: int, duplicates: int, skipped: int}
     */
    public function handle(GoogleAccount $account, ?Application $only = null): array
    {
        $result = ['status' => 'ok', 'threads' => 0, 'imported' => 0, 'duplicates' => 0, 'skipped' => 0];

        if (! $account->canReceiveReplies()) {
            $result['status'] = $account->needs_reconnect ? 'needs_reconnect' : 'missing_scope';

            return $result;
        }

        $user = $account->user;
        $startedAt = now();

        try {
            $this->trackSentThreads($user, $only);
            $this->trackReceivedThreads($account, $user, $only);
            $this->trackSubjectMatches($account, $user, $only);
            $this->importTrackedThreads($account, $user, $only, $result);
        } catch (GmailNotConnected) {
            $result['status'] = $account->needs_reconnect ? 'needs_reconnect' : 'missing_scope';

            if (! $account->needs_reconnect) {
                $account->update(['scopes' => trim(str_replace(GoogleAccount::GMAIL_READONLY_SCOPE, '', (string) $account->scopes))]);
            }
        } catch (ConnectionException|RequestException) {
            $result['status'] = 'failed';
        }

        if ($result['status'] === 'ok' && $only === null) {
            $account->update(['inbox_synced_at' => $startedAt]);
        }

        if ($result['imported'] > 0 || $result['status'] !== 'ok') {
            activity()
                ->causedBy($user)
                ->performedOn($account)
                ->withProperties($result)
                ->log('gmail replies synced');
        }

        return $result;
    }

    private function trackSentThreads(User $user, ?Application $only): void
    {
        CorrespondenceMessage::query()
            ->where('from_user_id', $user->id)
            ->where('is_imported', false)
            ->whereNotNull('gmail_thread_id')
            ->where('created_at', '>=', now()->subDays((int) config('google.inbox.thread_days')))
            ->when($only !== null, fn ($query) => $query->where('application_id', $only?->id))
            ->select(['application_id', 'gmail_thread_id'])
            ->distinct()
            ->get()
            ->each(fn (CorrespondenceMessage $sent) => $this->track($user, $sent->application_id, (string) $sent->gmail_thread_id));
    }

    /**
     * Find the thread of a portal email addressed to the staff member:
     * their Gmail thread id differs from the sender's, so it is looked up
     * by the email's RFC Message-ID.
     */
    private function trackReceivedThreads(GoogleAccount $account, User $user, ?Application $only): void
    {
        $received = CorrespondenceMessage::query()
            ->whereHas('participants', fn ($participants) => $participants->whereKey($user->id))
            ->where(fn ($query) => $query->whereNull('from_user_id')->orWhere('from_user_id', '!=', $user->id))
            ->where('is_imported', false)
            ->where('email_status', CorrespondenceEmailStatus::Sent)
            ->whereNotNull('rfc_message_id')
            ->where('created_at', '>=', now()->subDays((int) config('google.inbox.recipient_lookup_days')))
            ->whereDoesntHave('participants', fn ($participants) => $participants->whereKey($user->id)->whereNotNull('correspondence_message_participants.gmail_message_id'))
            ->when($only !== null, fn ($query) => $query->where('application_id', $only?->id))
            ->get();

        foreach ($received as $message) {
            $found = $this->mailbox->findMessageByRfcId($account, (string) $message->rfc_message_id);

            if ($found === null) {
                continue;
            }

            $message->participants()->syncWithoutDetaching([$user->id => ['gmail_message_id' => $found['id']]]);
            $this->track($user, $message->application_id, $found['threadId']);
        }
    }

    /**
     * Mailbox messages whose subject holds an application number the staff
     * member may see AND that belong to a thread the portal already
     * participates in (a non-imported correspondence message exists for
     * the application). Without the portal-origin check, any personal
     * email that happens to mention an application number in its subject
     * would be imported as correspondence.
     */
    private function trackSubjectMatches(GoogleAccount $account, User $user, ?Application $only): void
    {
        $days = (int) config('google.inbox.subject_scan_days');
        $since = $account->inbox_synced_at !== null
            ? $account->inbox_synced_at->copy()->subMinutes(10)->max(now()->subDays($days))
            : now()->subDays($days);

        $query = $only !== null
            ? 'subject:"'.$only->application_no.'" newer_than:'.$days.'d'
            : 'after:'.$since->timestamp;

        $hits = $this->mailbox->search($account, $query, (int) config('google.inbox.search_pages'));
        $known = CorrespondenceMailboxThread::query()->where('user_id', $user->id)->pluck('gmail_thread_id')->flip();
        $checked = [];

        foreach ($hits as $hit) {
            if ($known->has($hit['threadId']) || isset($checked[$hit['threadId']])) {
                continue;
            }

            $checked[$hit['threadId']] = true;
            $application = $this->applicationInSubject($this->mailbox->subjectOf($account, $hit['id']));

            if ($application !== null && $this->portalHasEmailed($application) && $user->can('viewCorrespondence', $application)) {
                $this->track($user, $application->id, $hit['threadId']);
            }
        }
    }

    /**
     * Whether the portal has sent at least one email for this application
     * (a non-imported correspondence message with a successful delivery).
     * This prevents subject-only matches from importing unrelated personal
     * emails that happen to contain an application number.
     */
    private function portalHasEmailed(Application $application): bool
    {
        return CorrespondenceMessage::query()
            ->where('application_id', $application->id)
            ->where('is_imported', false)
            ->exists();
    }

    /**
     * Remember that this Gmail thread of the staff member's mailbox
     * belongs to the application, so later runs read it.
     */
    private function track(User $user, int $applicationId, string $gmailThreadId): void
    {
        CorrespondenceMailboxThread::query()->firstOrCreate(
            ['user_id' => $user->id, 'gmail_thread_id' => $gmailThreadId],
            ['application_id' => $applicationId],
        );
    }

    private function applicationInSubject(?string $subject): ?Application
    {
        if ($subject === null || preg_match_all(self::APPLICATION_NUMBER_PATTERN, $subject, $matches) === 0) {
            return null;
        }

        return Application::query()->whereIn('application_no', $matches[0])->first();
    }

    /**
     * @param  array{status: string, threads: int, imported: int, duplicates: int, skipped: int}  $result
     */
    private function importTrackedThreads(GoogleAccount $account, User $user, ?Application $only, array &$result): void
    {
        $threads = CorrespondenceMailboxThread::query()
            ->where('user_id', $user->id)
            ->where('updated_at', '>=', now()->subDays((int) config('google.inbox.thread_days')))
            ->when($only !== null, fn ($query) => $query->where('application_id', $only?->id))
            ->with('application')
            ->get();

        foreach ($threads as $thread) {
            if ($thread->application === null) {
                continue;
            }

            $result['threads']++;

            $historyId = $this->mailbox->threadHistoryId($account, $thread->gmail_thread_id);

            if ($historyId !== null && $historyId === $thread->history_id) {
                continue;
            }

            $data = $this->mailbox->thread($account, $thread->gmail_thread_id);

            if ($data === null) {
                $thread->delete();

                continue;
            }

            foreach ((array) ($data['messages'] ?? []) as $raw) {
                $email = $this->parser->parse((array) $raw);

                if ($email !== null) {
                    $this->importEmail($email, $thread->application, $user, $account, $result);
                }
            }

            $thread->update(['history_id' => is_string($data['historyId'] ?? null) ? $data['historyId'] : $historyId]);
        }
    }

    /**
     * @param  array{status: string, threads: int, imported: int, duplicates: int, skipped: int}  $result
     */
    private function importEmail(ParsedEmail $email, Application $application, User $user, GoogleAccount $account, array &$result): void
    {
        if ($email->portalMessageId !== null) {
            $result['duplicates']++;

            return;
        }

        $existing = $this->existingMessage($email, $user);

        if ($existing !== null) {
            $result['duplicates']++;

            if ($existing->is_imported) {
                $this->backfillRecipients($existing, $email, $application);
                $this->joinExisting($existing, $email, $application, $user, $account);
            }

            return;
        }

        $staff = $this->staffOn($email, $application);

        if (! $staff->contains('id', $user->id)) {
            $result['skipped']++;

            return;
        }

        $route = $this->route($email, $staff);

        if ($route === null) {
            $result['skipped']++;

            return;
        }

        try {
            $message = $this->store($email, $application, $user, $staff, $route);
        } catch (UniqueConstraintViolationException) {
            $result['duplicates']++;

            return;
        }

        $result['imported']++;

        Notification::send(
            $staff->reject(fn (User $member) => $member->id === $route['fromUser']?->id),
            new CorrespondenceReplyImported($application, $message),
        );
    }

    private function existingMessage(ParsedEmail $email, User $user): ?CorrespondenceMessage
    {
        if ($email->rfcMessageId !== null) {
            $byMessageId = CorrespondenceMessage::query()->where('rfc_message_id', $email->rfcMessageId)->first();

            if ($byMessageId !== null) {
                return $byMessageId;
            }
        }

        return CorrespondenceMessage::query()
            ->where('gmail_message_id', $email->gmailMessageId)
            ->where('from_user_id', $user->id)
            ->first();
    }

    /**
     * An imported email stored before to_emails existed: fill every To
     * address from Gmail and make it readable to the other portal staff
     * who were on it (sender, To or CC).
     */
    private function backfillRecipients(CorrespondenceMessage $existing, ParsedEmail $email, Application $application): void
    {
        if ($existing->to_emails !== null || $email->to === []) {
            return;
        }

        $existing->disableLogging();
        $existing->forceFill(['to_emails' => $email->to])->save();

        $listed = $existing->participants()->pluck('users.id');

        $existing->participants()->attach(
            $this->staffOn($email, $application)->reject(fn (User $member) => $listed->contains($member->id))->pluck('id')->all(),
        );
    }

    /**
     * The staff member's own mailbox holds a message another member's sync
     * already imported: record their Gmail id (for attachment downloads),
     * or, if they were on it but not yet listed, make it readable to them.
     */
    private function joinExisting(CorrespondenceMessage $existing, ParsedEmail $email, Application $application, User $user, GoogleAccount $account): void
    {
        $listed = $existing->participants()->whereKey($user->id)->exists();

        if ($listed) {
            DB::table('correspondence_message_participants')
                ->where('correspondence_message_id', $existing->id)
                ->where('user_id', $user->id)
                ->whereNull('gmail_message_id')
                ->update(['gmail_message_id' => $email->gmailMessageId]);

            return;
        }

        $staff = $this->staffOn($email, $application);

        if (! $staff->contains('id', $user->id)) {
            return;
        }

        $existing->participants()->attach($user->id, ['gmail_message_id' => $email->gmailMessageId]);
        $user->notify(new CorrespondenceReplyImported($application, $existing));
    }

    /**
     * Portal staff on the email (sender, To or CC) who may view this
     * application's correspondence. The Super Admin has no party and is
     * never included.
     *
     * @return Collection<int, User>
     */
    private function staffOn(ParsedEmail $email, Application $application): Collection
    {
        $addresses = $email->addresses();

        return User::query()
            ->where(fn ($query) => $query
                ->whereIn(DB::raw('LOWER(email)'), $addresses)
                ->orWhereIn(DB::raw('LOWER(mail_to_email)'), $addresses)
                ->orWhereHas('googleAccount', fn ($account) => $account->whereIn(DB::raw('LOWER(google_email)'), $addresses)))
            ->with(['googleAccount', 'roles'])
            ->get()
            ->filter(fn (User $member) => CorrespondenceParty::forRole($member->staffRole()) !== null && $member->can('viewCorrespondence', $application))
            ->values();
    }

    /**
     * Who the email is from and to, as conversation parties: a portal
     * staff member's own party, the Registrar by the Registrar address,
     * and any other outside address as the Office. The "to" side is the
     * first recipient who is not on the sender's side (portal staff
     * first), which decides the conversation it belongs to.
     *
     * @param  Collection<int, User>  $staff
     * @return array{fromParty: CorrespondenceParty, fromUser: ?User, toParty: CorrespondenceParty, toUser: ?User, toEmail: string}|null
     */
    private function route(ParsedEmail $email, Collection $staff): ?array
    {
        $fromUser = $this->staffWithAddress($staff, $email->from);
        $fromParty = $fromUser !== null ? CorrespondenceParty::forRole($fromUser->staffRole()) : $this->externalParty($email->from);

        if ($fromParty === null) {
            return null;
        }

        $recipients = array_values(array_unique([...$email->to, ...$email->cc]));
        $staffRecipients = array_filter($recipients, fn (string $address) => $this->staffWithAddress($staff, $address) !== null);
        $outsideRecipients = array_diff($recipients, $staffRecipients);

        foreach ([...$staffRecipients, ...$outsideRecipients] as $address) {
            $toUser = $this->staffWithAddress($staff, $address);
            $toParty = $toUser !== null ? CorrespondenceParty::forRole($toUser->staffRole()) : $this->externalParty($address);

            if ($toParty !== null && $toParty !== $fromParty) {
                return ['fromParty' => $fromParty, 'fromUser' => $fromUser, 'toParty' => $toParty, 'toUser' => $toUser, 'toEmail' => $address];
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, User>  $staff
     */
    private function staffWithAddress(Collection $staff, string $address): ?User
    {
        return $staff->first(fn (User $member) => in_array($address, $this->addressesOf($member), true));
    }

    /**
     * @return array<int, string>
     */
    private function addressesOf(User $member): array
    {
        return array_values(array_filter([
            strtolower($member->email),
            $member->mail_to_email !== null ? strtolower($member->mail_to_email) : null,
            $member->googleAccount !== null ? strtolower($member->googleAccount->google_email) : null,
        ]));
    }

    private function externalParty(string $address): CorrespondenceParty
    {
        $registrar = ForwardApplication::registrarEmail();

        return $registrar !== null && strtolower($registrar) === $address
            ? CorrespondenceParty::Registrar
            : CorrespondenceParty::Office;
    }

    /**
     * @param  Collection<int, User>  $staff
     * @param  array{fromParty: CorrespondenceParty, fromUser: ?User, toParty: CorrespondenceParty, toUser: ?User, toEmail: string}  $route
     */
    private function store(ParsedEmail $email, Application $application, User $importer, Collection $staff, array $route): CorrespondenceMessage
    {
        $rfcMessageId = $email->rfcMessageId ?? 'import.'.sha1($email->gmailMessageId).'@import.invalid';

        return DB::transaction(function () use ($email, $application, $importer, $staff, $route, $rfcMessageId) {
            $message = new CorrespondenceMessage([
                'application_id' => $application->id,
                'conversation_id' => CorrespondenceConversation::between($application->id, $route['fromParty'], $route['toParty'])->id,
                'type' => CorrespondenceType::ImportedEmail,
                'author_id' => $importer->id,
                'from_party' => $route['fromParty'],
                'from_user_id' => $route['fromUser']?->id,
                'from_email' => $email->from,
                'to_party' => $route['toParty'],
                'to_user_id' => $route['toUser']?->id,
                'to_email' => $route['toEmail'],
                'to_emails' => $email->to !== [] ? $email->to : null,
                'body' => $email->body !== '' ? $email->body : null,
                'email_status' => CorrespondenceEmailStatus::NotEmailed,
                'rfc_message_id' => $rfcMessageId,
                'idempotency_key' => 'import:'.sha1($rfcMessageId),
                'is_imported' => true,
                'subject' => $email->subject !== '' ? $email->subject : null,
                'cc_emails' => $email->cc !== [] ? $email->cc : null,
                'sent_at' => $email->date,
            ]);

            $message->forceFill(['created_at' => $email->date->isFuture() ? now() : $email->date]);
            $message->disableLogging();
            $message->save();

            foreach ($email->attachments as $attachment) {
                $message->attachments()->create([
                    'application_id' => $application->id,
                    'uploaded_by' => $importer->id,
                    'original_name' => $attachment['name'],
                    'file_path' => null,
                    'gmail_part_id' => $attachment['partId'],
                    'mime_type' => $attachment['mime'],
                    'size' => $attachment['size'],
                ]);
            }

            $message->participants()->attach($staff->mapWithKeys(fn (User $member) => [
                $member->id => ['gmail_message_id' => $member->is($importer) ? $email->gmailMessageId : null],
            ])->all());

            return $message;
        });
    }
}
