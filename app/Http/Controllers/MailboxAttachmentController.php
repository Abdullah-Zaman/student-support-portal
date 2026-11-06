<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Gmail\GmailMessageParser;
use App\Support\Gmail\GmailNotConnected;
use App\Support\Gmail\MailboxClient;
use App\Support\Mailbox\AttachmentGuard;
use App\Support\Mailbox\MailboxAudit;
use App\Support\Mailbox\MessageAttachments;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloads one attachment of an email in the signed-in user's own Gmail.
 * It is only ever sent as a download with a generic type, never shown in
 * the browser, and refused when the guard finds the file unsafe. Nothing
 * is stored.
 */
class MailboxAttachmentController extends Controller
{
    public function show(Request $request, MailboxClient $client, AttachmentGuard $guard, string $message, string $part): Response
    {
        /** @var User $user */
        $user = $request->user();

        Gate::authorize('use-mailbox');

        abort_unless(preg_match('/^[A-Za-z0-9]{1,64}$/D', $message) === 1 && preg_match('/^[0-9.]{1,20}$/D', $part) === 1, 404);

        try {
            $payload = (array) $client->get($user, 'messages/'.$message, ['format' => 'full', 'fields' => 'payload'])->json('payload', []);
            $attachment = MessageAttachments::find($payload, $part);

            abort_if($attachment === null, 404);
            abort_if($guard->downloadNameProblem($attachment['name']) !== null, 403, __('This file type is blocked for safety.'));
            abort_if($attachment['size'] > $guard->maxBytes(), 403, __('This file is too big.'));

            $data = $attachment['data'];

            if ($data === '') {
                $data = (string) $client->get($user, 'messages/'.$message.'/attachments/'.rawurlencode($attachment['attachmentId']))->json('data', '');
            }
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (GmailNotConnected) {
            abort(409, __('Reconnect your Gmail to download this file.'));
        } catch (RequestException $exception) {
            abort_if($exception->response->status() === 404, 404);
            abort(502, __('Gmail could not be reached. Try again in a moment.'));
        } catch (ConnectionException) {
            abort(502, __('Gmail could not be reached. Try again in a moment.'));
        }

        $bytes = GmailMessageParser::decodeBase64Url($data);
        $problem = $guard->problem($attachment['name'], $bytes, forDownload: true);

        if ($problem !== null) {
            MailboxAudit::record($user, 'blocked attachment', ['message_id' => $message, 'part' => $part]);
            abort(403, $problem);
        }

        MailboxAudit::record($user, 'downloaded attachment', ['message_id' => $message, 'part' => $part]);

        return response($bytes, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $attachment['name'], $this->asciiFallback($attachment['name'])),
            'Content-Length' => (string) strlen($bytes),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function asciiFallback(string $name): string
    {
        $ascii = trim((string) preg_replace('/[^A-Za-z0-9._ -]+/', '_', $name));

        return $ascii !== '' ? $ascii : 'attachment';
    }
}
