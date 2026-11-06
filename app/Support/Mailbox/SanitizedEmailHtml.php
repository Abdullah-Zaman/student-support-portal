<?php

namespace App\Support\Mailbox;

/**
 * The result of sanitizing one HTML email: safe markup plus how many
 * remote images were held back.
 */
final readonly class SanitizedEmailHtml
{
    public function __construct(public string $html, public int $blockedImages) {}
}
