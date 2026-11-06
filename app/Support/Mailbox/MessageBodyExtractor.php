<?php

namespace App\Support\Mailbox;

use App\Support\Gmail\GmailMessageParser;

/**
 * Finds the HTML (or else plain text) body in a Gmail message payload.
 * Text is turned into escaped HTML so one safe path renders both.
 */
class MessageBodyExtractor
{
    private const MAX_BYTES = 1_000_000;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function html(array $payload): string
    {
        $html = $this->find($payload, 'text/html');

        if ($html !== null) {
            return $html;
        }

        $text = $this->find($payload, 'text/plain') ?? '';

        return '<pre>'.e($text).'</pre>';
    }

    /**
     * The plain text of an email that has no HTML part, or null when it
     * has HTML (or no text at all) and must be shown in the sandboxed frame.
     *
     * @param  array<string, mixed>  $payload
     */
    public function plainTextOnly(array $payload): ?string
    {
        if ($this->find($payload, 'text/html') !== null) {
            return null;
        }

        return $this->find($payload, 'text/plain');
    }

    /**
     * @param  array<string, mixed>  $part
     */
    private function find(array $part, string $mime): ?string
    {
        $type = strtolower((string) ($part['mimeType'] ?? ''));
        $isAttachment = ($part['filename'] ?? '') !== '';
        $data = $part['body']['data'] ?? null;

        if ($type === $mime && ! $isAttachment && is_string($data) && $data !== '') {
            return mb_scrub(substr(GmailMessageParser::decodeBase64Url($data), 0, self::MAX_BYTES));
        }

        foreach ((array) ($part['parts'] ?? []) as $child) {
            if (is_array($child) && ($found = $this->find($child, $mime)) !== null) {
                return $found;
            }
        }

        return null;
    }
}
