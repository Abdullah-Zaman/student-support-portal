<?php

namespace App\Support\Mailbox;

use App\Support\Gmail\GmailMessageParser;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Throwable;

/**
 * The few facts about a received email that a reply or forward needs,
 * read from a Gmail message resource (format=full). Held only for the
 * length of one request; never stored.
 */
final readonly class OriginalMessage
{
    /**
     * @param  list<string>  $replyTo
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  list<array{name: string, mime: string, size: int, attachmentId: string}>  $attachments
     */
    public function __construct(
        public string $id,
        public string $threadId,
        public ?string $rfcMessageId,
        public string $references,
        public string $subject,
        public string $fromAddress,
        public string $fromName,
        public array $replyTo,
        public array $to,
        public array $cc,
        public string $date,
        public string $text,
        public array $attachments,
    ) {}

    /**
     * @param  array<string, mixed>  $message
     */
    public static function fromGmail(array $message): ?self
    {
        $id = (string) ($message['id'] ?? '');
        $threadId = (string) ($message['threadId'] ?? '');
        $payload = (array) ($message['payload'] ?? []);

        if (preg_match('/^[A-Za-z0-9]{1,64}$/D', $id) !== 1 || preg_match('/^[A-Za-z0-9]{1,64}$/D', $threadId) !== 1) {
            return null;
        }

        $headers = [];

        foreach ((array) ($payload['headers'] ?? []) as $header) {
            $name = strtolower((string) ($header['name'] ?? ''));

            if ($name !== '' && ! isset($headers[$name])) {
                $headers[$name] = (string) ($header['value'] ?? '');
            }
        }

        [$fromName, $fromAddress] = self::single($headers['from'] ?? '');

        if ($fromAddress === '') {
            return null;
        }

        $parsed = (new GmailMessageParser)->parse($message);
        $millis = (int) ($message['internalDate'] ?? 0);

        return new self(
            id: $id,
            threadId: $threadId,
            rfcMessageId: self::messageId($headers['message-id'] ?? ''),
            references: self::references($headers['references'] ?? ''),
            subject: Str::limit(self::oneLine($headers['subject'] ?? ''), 250, ''),
            fromAddress: $fromAddress,
            fromName: Str::limit(self::oneLine($fromName), 120, ''),
            replyTo: self::many($headers['reply-to'] ?? ''),
            to: self::many($headers['to'] ?? ''),
            cc: self::many($headers['cc'] ?? ''),
            date: $millis > 0 ? now()->setTimestamp(intdiv($millis, 1000))->format('D, j M Y \a\t g:i A') : '',
            text: $parsed->body ?? '',
            attachments: self::attachmentsOf($payload),
        );
    }

    /**
     * @return array{0: string, 1: string} display name and valid lower-case address
     */
    private static function single(string $header): array
    {
        try {
            $address = Address::create($header);
        } catch (Throwable) {
            return ['', ''];
        }

        $email = strtolower($address->getAddress());

        return [$address->getName(), OutgoingAddresses::isValid($email) ? $email : ''];
    }

    /**
     * @return list<string>
     */
    private static function many(string $header): array
    {
        preg_match_all('/[A-Z0-9._%+\'\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $header, $matches);

        return array_values(array_filter(
            array_unique(array_map('strtolower', $matches[0])),
            fn (string $address): bool => OutgoingAddresses::isValid($address),
        ));
    }

    private static function oneLine(string $value): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));
    }

    private static function messageId(string $header): ?string
    {
        $id = trim($header);

        return preg_match('/^<[^<>\s\x00-\x1F\x7F]{1,250}>$/', $id) === 1 ? $id : null;
    }

    private static function references(string $header): string
    {
        preg_match_all('/<[^<>\s\x00-\x1F\x7F]{1,250}>/', $header, $matches);

        return implode(' ', array_slice($matches[0], -20));
    }

    /**
     * @param  array<string, mixed>  $part
     * @return list<array{name: string, mime: string, size: int, attachmentId: string}>
     */
    private static function attachmentsOf(array $part): array
    {
        $found = [];
        $name = (string) ($part['filename'] ?? '');
        $attachmentId = (string) ($part['body']['attachmentId'] ?? '');

        if ($name !== '' && $attachmentId !== '') {
            $clean = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/', ' ', basename(str_replace('\\', '/', $name))));

            $found[] = [
                'name' => Str::limit($clean !== '' ? $clean : 'attachment', 200, ''),
                'mime' => preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#i', (string) ($part['mimeType'] ?? '')) === 1 ? (string) $part['mimeType'] : 'application/octet-stream',
                'size' => (int) ($part['body']['size'] ?? 0),
                'attachmentId' => $attachmentId,
            ];
        }

        foreach ((array) ($part['parts'] ?? []) as $child) {
            $found = [...$found, ...self::attachmentsOf((array) $child)];
        }

        return $found;
    }
}
