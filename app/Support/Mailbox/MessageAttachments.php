<?php

namespace App\Support\Mailbox;

use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Finds the downloadable attachments in a Gmail message payload.
 */
class MessageAttachments
{
    /**
     * @param  array<string, mixed>  $part
     * @return list<array{partId: string, name: string, mime: string, size: int, attachmentId: string, data: string}>
     */
    public static function of(array $part): array
    {
        $found = [];
        $name = (string) ($part['filename'] ?? '');
        $partId = (string) ($part['partId'] ?? '');
        $attachmentId = (string) ($part['body']['attachmentId'] ?? '');
        $data = is_string($part['body']['data'] ?? null) ? $part['body']['data'] : '';

        if ($name !== '' && $partId !== '' && ($attachmentId !== '' || $data !== '')) {
            $found[] = [
                'partId' => $partId,
                'name' => self::cleanName($name),
                'mime' => (string) ($part['mimeType'] ?? 'application/octet-stream'),
                'size' => (int) ($part['body']['size'] ?? 0),
                'attachmentId' => $attachmentId,
                'data' => $data,
            ];
        }

        foreach ((array) ($part['parts'] ?? []) as $child) {
            $found = [...$found, ...self::of((array) $child)];
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{partId: string, name: string, mime: string, size: int, attachmentId: string, data: string}|null
     */
    public static function find(array $payload, string $partId): ?array
    {
        foreach (self::of($payload) as $attachment) {
            if ($attachment['partId'] === $partId) {
                return $attachment;
            }
        }

        return null;
    }

    public static function cleanName(string $name): string
    {
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/', ' ', basename(str_replace('\\', '/', $name))));

        return Str::limit($clean !== '' ? $clean : 'attachment', 200, '');
    }

    public static function sizeLabel(int $bytes): string
    {
        return Number::fileSize($bytes, precision: 1);
    }
}
