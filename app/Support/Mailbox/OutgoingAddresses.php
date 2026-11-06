<?php

namespace App\Support\Mailbox;

/**
 * Strict parsing of typed recipient lists and single header values for
 * outgoing mail. Plain addresses only, separated by commas or semicolons;
 * any control character (CR, LF, NUL and the rest) is refused outright so
 * a value can never start a new header.
 */
final class OutgoingAddresses
{
    private const MAX_ADDRESS_LENGTH = 254;

    /**
     * @return list<string> unique lower-case addresses, in the order typed
     *
     * @throws InvalidOutgoingMail
     */
    public static function parse(string $input): array
    {
        self::assertNoControlCharacters($input);

        $addresses = [];

        foreach (preg_split('/[,;]/', $input) ?: [] as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            if (! self::isValid($part)) {
                throw new InvalidOutgoingMail(__('":address" is not a valid email address.', ['address' => mb_strimwidth($part, 0, 60, '…')]));
            }

            $addresses[strtolower($part)] = strtolower($part);
        }

        return array_values($addresses);
    }

    /**
     * Like parse, but silently drops what is not a valid address (for
     * draft autosave, where half-typed recipients are normal).
     *
     * @return list<string>
     */
    public static function parseLeniently(string $input): array
    {
        $addresses = [];

        foreach (preg_split('/[,;\r\n]/', $input) ?: [] as $part) {
            $part = trim($part);

            if ($part !== '' && self::isValid($part)) {
                $addresses[strtolower($part)] = strtolower($part);
            }
        }

        return array_values($addresses);
    }

    public static function isValid(string $address): bool
    {
        return strlen($address) <= self::MAX_ADDRESS_LENGTH
            && preg_match('/[\x00-\x20\x7F<>",;\\\\()\[\]:]/', $address) !== 1
            && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * @throws InvalidOutgoingMail when the value has CR, LF, NUL or any other control character
     */
    public static function assertNoControlCharacters(string $value): void
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            throw new InvalidOutgoingMail(__('Line breaks and control characters are not allowed here.'));
        }
    }
}
