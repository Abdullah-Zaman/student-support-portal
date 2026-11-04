<?php

namespace App\Support\Verification;

/**
 * What the card text says about one student: the registration number and
 * name found on it (only these are ever stored) and whether each matches.
 */
final class CardMatch
{
    public function __construct(
        public readonly ?string $extractedName,
        public readonly ?string $extractedRegistrationNo,
        public readonly bool $nameMatched,
        public readonly bool $rollMatched,
    ) {}
}
