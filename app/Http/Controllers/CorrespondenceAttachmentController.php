<?php

namespace App\Http\Controllers;

use App\Models\CorrespondenceAttachment;
use App\Models\GoogleAccount;
use App\Support\Gmail\GmailMailbox;
use App\Support\Gmail\GmailMessageParser;
use App\Support\Gmail\GmailNotConnected;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CorrespondenceAttachmentController extends Controller
{
    public function show(CorrespondenceAttachment $attachment, GmailMailbox $mailbox): Response
    {
        Gate::authorize('view', $attachment);

        if ($attachment->file_path !== null) {
            return Storage::disk('local')->download($attachment->file_path, $attachment->original_name);
        }

        return $this->downloadFromGmail($attachment, $mailbox);
    }

    /**
     * An attachment of an imported email is not stored in the portal: it is
     * fetched now from the viewer's own mailbox and streamed to them.
     */
    private function downloadFromGmail(CorrespondenceAttachment $attachment, GmailMailbox $mailbox): StreamedResponse
    {
        $user = Auth::user();
        $account = $user->googleAccount;
        $gmailMessageId = DB::table('correspondence_message_participants')
            ->where('correspondence_message_id', $attachment->correspondence_message_id)
            ->where('user_id', $user->id)
            ->value('gmail_message_id');

        abort_if($account === null || ! $account->canReceiveReplies() || $gmailMessageId === null, 409, __('Connect Gmail (with reply access) and let the portal check your mailbox to download this file.'));

        try {
            $bytes = $this->bytes($attachment, $mailbox, $account, (string) $gmailMessageId);
        } catch (GmailNotConnected|RequestException|ConnectionException) {
            abort(502, __('Gmail could not provide this file. Try again, or open it in your mailbox.'));
        }

        abort_if($bytes === null, 404);

        return response()->streamDownload(
            function () use ($bytes): void {
                echo $bytes;
            },
            $attachment->original_name,
            ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    private function bytes(CorrespondenceAttachment $attachment, GmailMailbox $mailbox, GoogleAccount $account, string $gmailMessageId): ?string
    {
        $message = $mailbox->message($account, $gmailMessageId);
        $part = $message !== null ? $this->findPart((array) ($message['payload'] ?? []), (string) $attachment->gmail_part_id) : null;

        if ($part === null) {
            return null;
        }

        if (is_string($part['body']['attachmentId'] ?? null)) {
            return $mailbox->attachmentBytes($account, $gmailMessageId, $part['body']['attachmentId']);
        }

        return is_string($part['body']['data'] ?? null) ? GmailMessageParser::decodeBase64Url($part['body']['data']) : null;
    }

    /**
     * @param  array<string, mixed>  $part
     * @return array<string, mixed>|null
     */
    private function findPart(array $part, string $partId): ?array
    {
        if ((string) ($part['partId'] ?? '') === $partId) {
            return $part;
        }

        foreach ((array) ($part['parts'] ?? []) as $child) {
            $found = $this->findPart((array) $child, $partId);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
