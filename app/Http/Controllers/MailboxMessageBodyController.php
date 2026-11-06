<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Gmail\GmailNotConnected;
use App\Support\Gmail\MailboxClient;
use App\Support\Mailbox\EmailHtmlSanitizer;
use App\Support\Mailbox\MessageBodyExtractor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;

/**
 * Serves one received email as a standalone, sanitized HTML document for
 * the sandboxed iframe on the mailbox page. The message is fetched live
 * from the signed-in user's own Gmail and never stored. The document has
 * its own CSP: the only script that can run is the portal's own height
 * reporter (it carries a per-response nonce; email scripts are stripped
 * and could not run anyway), no network except images, and only when the
 * user chose "Load images".
 */
class MailboxMessageBodyController extends Controller
{
    public function show(Request $request, MailboxClient $client, MessageBodyExtractor $extractor, string $message): Response
    {
        /** @var User $user */
        $user = $request->user();

        Gate::authorize('use-mailbox');

        abort_unless(preg_match('/^[A-Za-z0-9]{1,64}$/D', $message) === 1, 404);

        $loadImages = $request->boolean('images');

        try {
            $payload = (array) $client->get($user, 'messages/'.$message, ['format' => 'full'])->json('payload', []);
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (GmailNotConnected) {
            return $this->document('<p class="note">'.e(__('Reconnect your Gmail to read this email.')).'</p>', false);
        } catch (RequestException $exception) {
            abort_if($exception->response->status() === 404, 404);

            return $this->document('<p class="note">'.e(__('Gmail could not be reached. Try again in a moment.')).'</p>', false);
        } catch (ConnectionException) {
            return $this->document('<p class="note">'.e(__('Gmail could not be reached. Try again in a moment.')).'</p>', false);
        }

        $sanitizer = new EmailHtmlSanitizer(fn (string $target): string => URL::temporarySignedRoute(
            'mailbox.link',
            now()->addHours(12),
            ['u' => $target],
        ));

        $clean = $sanitizer->sanitize($extractor->html($payload), $loadImages);

        return $this->document($clean->html, $loadImages, reportHeight: true);
    }

    private function document(string $body, bool $loadImages, bool $reportHeight = false): Response
    {
        $nonce = $reportHeight ? base64_encode(random_bytes(16)) : null;
        $html = view('mailbox.body-document', ['body' => $body, 'nonce' => $nonce])->render();

        $policy = implode('; ', [
            "default-src 'none'",
            $nonce !== null ? "script-src 'nonce-{$nonce}'" : "script-src 'none'",
            "style-src 'unsafe-inline'",
            $loadImages ? 'img-src https: http: data:' : 'img-src data:',
            "frame-ancestors 'self'",
            "base-uri 'none'",
            "form-action 'none'",
        ]);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => $policy,
        ]);
    }
}
