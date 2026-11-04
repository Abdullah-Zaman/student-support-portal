<?php

namespace App\Support\Gmail;

use App\Support\Correspondence\CorrespondenceEmailBuilder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns a Gmail API message resource (format=full) into a ParsedEmail. The
 * body is reduced to plain text with no markup, scripts or quoted reply
 * history, so it is safe to show escaped in the thread.
 */
class GmailMessageParser
{
    public const MAX_BODY_LENGTH = 20000;

    /**
     * @param  array<string, mixed>  $message
     */
    public function parse(array $message): ?ParsedEmail
    {
        $id = $message['id'] ?? null;
        $threadId = $message['threadId'] ?? null;

        if (! is_string($id) || ! is_string($threadId)) {
            return null;
        }

        $payload = (array) ($message['payload'] ?? []);
        $headers = $this->headers($payload);
        $from = $this->addresses($headers['from'] ?? '');

        if ($from === []) {
            return null;
        }

        $rfcId = $this->messageId($headers['message-id'] ?? '');
        $portalId = trim((string) ($headers[strtolower(CorrespondenceEmailBuilder::PORTAL_HEADER)] ?? ''));

        return new ParsedEmail(
            gmailMessageId: $id,
            threadId: $threadId,
            rfcMessageId: $rfcId,
            portalMessageId: $portalId !== '' ? $portalId : null,
            subject: Str::limit($this->clean((string) ($headers['subject'] ?? '')), 250, ''),
            from: $from[0],
            fromName: Str::limit($this->displayName($headers['from'] ?? '', $from[0]), 120, ''),
            to: $this->addresses($headers['to'] ?? ''),
            cc: $this->addresses($headers['cc'] ?? ''),
            date: $this->date($headers['date'] ?? null, $message['internalDate'] ?? null),
            body: $this->body($payload),
            attachments: $this->attachments($payload),
        );
    }

    public static function decodeBase64Url(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'), false);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string> lower-case header name => value
     */
    private function headers(array $payload): array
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
     * @return array<int, string>
     */
    private function addresses(string $header): array
    {
        preg_match_all('/[A-Z0-9._%+\'\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $header, $matches);

        return array_values(array_unique(array_map('strtolower', $matches[0])));
    }

    private function displayName(string $header, string $fallback): string
    {
        $name = trim((string) preg_replace('/<[^>]*>/', '', $header), " \t\"'");

        return $name !== '' ? $this->clean($name) : $fallback;
    }

    private function messageId(string $header): ?string
    {
        $id = trim($header, " \t<>");

        return $id !== '' ? Str::limit($id, 250, '') : null;
    }

    private function date(?string $header, mixed $internalDate): CarbonInterface
    {
        if (is_numeric($internalDate)) {
            return self::inAppTimezone(Carbon::createFromTimestampMs((int) $internalDate));
        }

        try {
            return self::inAppTimezone($header !== null ? Carbon::parse($header) : now());
        } catch (Throwable) {
            return now();
        }
    }

    /**
     * A Gmail date expressed in the app timezone. Models store the wall
     * clock of the instance they are given, so every importer must pass
     * dates through here instead of saving a UTC instance.
     */
    public static function inAppTimezone(CarbonInterface $date): CarbonInterface
    {
        return Carbon::instance($date)->setTimezone(config('app.timezone'));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function body(array $payload): string
    {
        $plain = $this->findPart($payload, 'text/plain');

        if ($plain !== null) {
            $text = $plain;
        } else {
            $html = $this->findPart($payload, 'text/html');
            $text = $html !== null ? $this->htmlToText($html) : '';
        }

        return Str::limit($this->withoutQuotedReply($this->clean($text, keepNewlines: true)), self::MAX_BODY_LENGTH, '…');
    }

    /**
     * The decoded text of the first non-attachment part of the type.
     *
     * @param  array<string, mixed>  $part
     */
    private function findPart(array $part, string $mimeType): ?string
    {
        $isAttachment = (string) ($part['filename'] ?? '') !== '';

        if (! $isAttachment && strtolower((string) ($part['mimeType'] ?? '')) === $mimeType && is_string($part['body']['data'] ?? null)) {
            return self::decodeBase64Url($part['body']['data']);
        }

        foreach ((array) ($part['parts'] ?? []) as $child) {
            $found = $this->findPart((array) $child, $mimeType);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private function htmlToText(string $html): string
    {
        $html = (string) preg_replace('#<(script|style|head)\b[^>]*>.*?</\1>#is', '', $html);
        $html = (string) preg_replace('#<br\s*/?>|</(p|div|tr|li|h[1-6])>#i', "\n", $html);

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Drop the history a reply quotes ("On … wrote:", "> …", "-----Original
     * Message-----"): it is already in the thread.
     */
    private function withoutQuotedReply(string $text): string
    {
        $text = (string) preg_replace('/^[ \t]*On\b[^\n]*(?:\n[^\n]*){0,2}?\bwrote:[ \t]*$.*/ims', '', $text);
        $kept = [];

        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^\s*(On.{5,200} wrote:|-{2,}\s*Original Message\s*-{2,}|_{5,}|From:\s.+@.+)\s*$/i', $line) === 1) {
                break;
            }

            if (str_starts_with(ltrim($line), '>')) {
                continue;
            }

            $kept[] = $line;
        }

        return trim(implode("\n", $kept));
    }

    /**
     * Valid UTF-8 without control characters. Markup was already removed
     * from HTML bodies; the views escape everything on output.
     */
    private function clean(string $text, bool $keepNewlines = false): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);

        if (! $keepNewlines) {
            return trim((string) preg_replace('/\s+/u', ' ', $text));
        }

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /**
     * Attachments (parts with a file name) as metadata; the bytes are
     * downloaded on demand through the authorized controller.
     *
     * @param  array<string, mixed>  $part
     * @return array<int, array{name: string, mime: string, size: int, partId: string}>
     */
    private function attachments(array $part): array
    {
        $found = [];
        $name = (string) ($part['filename'] ?? '');
        $partId = (string) ($part['partId'] ?? '');

        if ($name !== '' && $partId !== '' && (isset($part['body']['attachmentId']) || isset($part['body']['data']))) {
            $found[] = [
                'name' => Str::limit($this->cleanFileName($name), 200, ''),
                'mime' => Str::limit((string) ($part['mimeType'] ?? 'application/octet-stream'), 100, ''),
                'size' => (int) ($part['body']['size'] ?? 0),
                'partId' => $partId,
            ];
        }

        foreach ((array) ($part['parts'] ?? []) as $child) {
            $found = [...$found, ...$this->attachments((array) $child)];
        }

        return $found;
    }

    private function cleanFileName(string $name): string
    {
        $name = $this->clean(basename(str_replace('\\', '/', $name)));

        return $name !== '' ? $name : 'attachment';
    }
}
