<?php

namespace App\Support\Mailbox;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Throwable;

/**
 * Turns a Gmail thread (format=full) into what the thread view shows: one
 * entry per message with the sender's avatar, times, a "to me" summary,
 * and either escaped plain text (with the quoted history split off) or
 * the address of the sandboxed body frame. Built per request and never
 * stored; the view escapes every value.
 */
class ThreadPresenter
{
    private const MAX_INLINE_TEXT = 100000;

    public function __construct(private MessageBodyExtractor $extractor, private AttachmentGuard $attachmentGuard) {}

    /**
     * @param  array<string, mixed>  $message
     * @param  Collection<string, User>  $portalUsers  portal users keyed by lower-case email
     * @return array<string, mixed>|null
     */
    public function present(array $message, string $ownAddress, Collection $portalUsers): ?array
    {
        $id = (string) ($message['id'] ?? '');

        if (preg_match('/^[A-Za-z0-9]{1,64}$/D', $id) !== 1) {
            return null;
        }

        $payload = (array) ($message['payload'] ?? []);
        $headers = $this->headers($payload);
        [$name, $address] = $this->sender($headers['from'] ?? '');
        $portalUser = $portalUsers->get(strtolower($address));
        $date = $this->dateOf($message);

        $text = $this->extractor->plainTextOnly($payload);
        $parts = $text !== null ? QuotedTextSplitter::split(Str::limit($text, self::MAX_INLINE_TEXT, '')) : ['visible' => '', 'quoted' => ''];
        $inline = null;
        $remoteImages = false;

        if ($text === null) {
            $clean = (new EmailHtmlSanitizer(LinkGuard::signedUrl(...)))
                ->sanitize($this->extractor->html($payload));
            $remoteImages = $clean->blockedImages > 0;
            $inline = $remoteImages ? null : SimpleEmailBody::from($clean->html);
        }

        return [
            'id' => $id,
            'from_name' => $name,
            'from_address' => $address,
            'avatar_name' => $portalUser instanceof User ? $portalUser->name : ($name !== '' ? $name : $address),
            'avatar_url' => $portalUser instanceof User && Gate::allows('viewPhoto', $portalUser) ? $portalUser->avatarUrl() : null,
            'initials' => $portalUser instanceof User ? $portalUser->initials() : $this->initials($name, $address),
            'to_summary' => $this->summary($headers['to'] ?? '', $headers['cc'] ?? '', $ownAddress),
            'recipients' => array_values(array_filter([
                ['label' => __('From'), 'value' => trim(($name !== '' ? $name.' ' : '').'<'.$address.'>')],
                ['label' => __('To'), 'value' => $headers['to'] ?? ''],
                ['label' => __('Cc'), 'value' => $headers['cc'] ?? ''],
            ], fn (array $row): bool => $row['value'] !== '')),
            'date_short' => $date?->isToday() ? $date->format('g:i A') : $date?->format('j M'),
            'date_full' => $date === null ? '' : ($date->isToday() ? $date->format('g:i A') : $date->format('j M Y, g:i A')).' ('.$date->diffForHumans().')',
            'unread' => in_array('UNREAD', (array) ($message['labelIds'] ?? []), true),
            'mismatch' => (new SenderCheck)->nameDoesNotMatchAddress($name, $address),
            'snippet' => Str::limit(html_entity_decode((string) ($message['snippet'] ?? '')), 140, '…'),
            'kind' => $text !== null ? 'text' : ($inline !== null ? 'inline' : 'html'),
            'starred' => in_array('STARRED', (array) ($message['labelIds'] ?? []), true),
            'html_visible' => $inline['visible'] ?? '',
            'html_quoted' => $inline['quoted'] ?? '',
            'text_visible' => $parts['visible'],
            'text_quoted' => $parts['quoted'],
            'has_remote_images' => $remoteImages,
            'attachments' => $this->attachments($id, $payload),
            'application_numbers' => $this->applicationNumbers(($headers['subject'] ?? '').' '.$parts['visible']),
            'body_url' => route('mailbox.body', ['message' => $id]),
            'body_url_with_images' => route('mailbox.body', ['message' => $id, 'images' => 1]),
            'reply_url' => route('mailbox.compose', ['mode' => 'reply', 'message' => $id]),
            'reply_all_url' => route('mailbox.compose', ['mode' => 'replyAll', 'message' => $id]),
            'forward_url' => route('mailbox.compose', ['mode' => 'forward', 'message' => $id]),
        ];
    }

    /**
     * Application numbers (such as SE-2026-000001) written in the subject
     * or visible text. They are only candidates: the thread view keeps the
     * ones the user may really see and builds the links itself.
     *
     * @return list<string>
     */
    private function applicationNumbers(string $text): array
    {
        preg_match_all('/\b[A-Z]{2,10}-\d{4}-\d{6}\b/', $text, $matches);

        return array_slice(array_values(array_unique($matches[0])), 0, 3);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{name: string, size: string, url: string|null, blocked: string|null, gmail_url: string}>
     */
    private function attachments(string $messageId, array $payload): array
    {
        return array_map(function (array $attachment) use ($messageId): array {
            $blocked = $this->attachmentGuard->listingProblem($attachment['name'], $attachment['size']);

            return [
                'name' => $attachment['name'],
                'size' => MessageAttachments::sizeLabel($attachment['size']),
                'url' => $blocked === null ? route('mailbox.attachment', ['message' => $messageId, 'part' => $attachment['partId']]) : null,
                'blocked' => $blocked,
                'gmail_url' => 'https://mail.google.com/mail/u/0/#all/'.$messageId,
            ];
        }, MessageAttachments::of($payload));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string> lower-case header name => value
     */
    public function headers(array $payload): array
    {
        $headers = [];

        foreach ((array) ($payload['headers'] ?? []) as $header) {
            $name = strtolower((string) ($header['name'] ?? ''));

            if ($name !== '' && ! isset($headers[$name])) {
                $headers[$name] = (string) ($header['value'] ?? '');
            }
        }

        return $headers;
    }

    /**
     * @return array{0: string, 1: string} display name and address
     */
    public function sender(string $from): array
    {
        try {
            $address = Address::create($from);

            return [$address->getName(), $address->getAddress()];
        } catch (Throwable) {
            return [Str::limit($from, 120, ''), ''];
        }
    }

    /**
     * "to me", "to me, Sara" or "to Sara, Omar and 2 more".
     */
    private function summary(string $to, string $cc, string $ownAddress): string
    {
        $labels = [];

        foreach ([$to, $cc] as $header) {
            preg_match_all('/(?:"?([^"<,;]*?)"?\s*)?<([^<>\s]+@[^<>\s]+)>|([^\s,;<>"]+@[^\s,;<>"]+)/', $header, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $address = strtolower(($match[2] ?? '') !== '' ? $match[2] : ($match[3] ?? ''));
                $name = trim((string) ($match[1] ?? ''));
                $labels[$address] = strtolower($ownAddress) === $address ? __('me') : ($name !== '' ? $name : $address);
            }
        }

        $labels = array_values($labels);

        if ($labels === []) {
            return '';
        }

        usort($labels, fn (string $a, string $b): int => ($b === __('me')) <=> ($a === __('me')));
        $shown = array_slice($labels, 0, 2);
        $more = count($labels) - count($shown);

        return __('to').' '.implode(', ', $shown).($more > 0 ? ' '.__('and :count more', ['count' => $more]) : '');
    }

    private function initials(string $name, string $address): string
    {
        $source = $name !== '' ? $name : Str::before($address, '@');
        $initials = Str::upper(Str::initials($source, true));

        $result = Str::length($initials) > 1 ? Str::substr($initials, 0, 1).Str::substr($initials, -1) : $initials;

        return $result !== '' ? $result : '?';
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function dateOf(array $message): ?CarbonInterface
    {
        $millis = (int) ($message['internalDate'] ?? 0);

        return $millis > 0 ? now()->setTimestamp(intdiv($millis, 1000)) : null;
    }
}
