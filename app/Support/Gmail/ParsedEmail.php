<?php

namespace App\Support\Gmail;

use Carbon\CarbonInterface;

/**
 * One email of a Gmail thread, reduced to what the portal stores:
 * addresses, date, a sanitized plain-text body and attachment metadata.
 */
final readonly class ParsedEmail
{
    /**
     * @param  array<int, string>  $to
     * @param  array<int, string>  $cc
     * @param  array<int, array{name: string, mime: string, size: int, partId: string}>  $attachments
     */
    public function __construct(
        public string $gmailMessageId,
        public string $threadId,
        public ?string $rfcMessageId,
        public ?string $portalMessageId,
        public string $subject,
        public string $from,
        public string $fromName,
        public array $to,
        public array $cc,
        public CarbonInterface $date,
        public string $body,
        public array $attachments,
    ) {}

    /**
     * Every address on the email (sender, To and CC), lower case.
     *
     * @return array<int, string>
     */
    public function addresses(): array
    {
        return array_values(array_unique([$this->from, ...$this->to, ...$this->cc]));
    }
}
