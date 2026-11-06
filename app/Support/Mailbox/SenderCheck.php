<?php

namespace App\Support\Mailbox;

use Illuminate\Support\Str;

/**
 * Spots a From line whose display name pretends to be a different address
 * or domain than the one the email really came from.
 */
class SenderCheck
{
    public function nameDoesNotMatchAddress(string $displayName, string $address): bool
    {
        $address = strtolower(trim($address));
        $addressDomain = str_contains($address, '@') ? Str::afterLast($address, '@') : '';

        if (preg_match_all('/[A-Za-z0-9._%+\-]+@([A-Za-z0-9.\-]+\.[A-Za-z]{2,})/', $displayName, $found, PREG_SET_ORDER) > 0) {
            foreach ($found as $match) {
                if (strtolower($match[0]) !== $address) {
                    return true;
                }
            }

            return false;
        }

        if (preg_match_all('/\b((?:[A-Za-z0-9\-]+\.)+[A-Za-z]{2,})\b/', $displayName, $domains) > 0) {
            foreach ($domains[1] as $domain) {
                $domain = strtolower($domain);

                if ($domain !== $addressDomain && ! str_ends_with($addressDomain, '.'.$domain)) {
                    return true;
                }
            }
        }

        return false;
    }
}
