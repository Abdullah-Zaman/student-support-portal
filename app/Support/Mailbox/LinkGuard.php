<?php

namespace App\Support\Mailbox;

use Illuminate\Support\Str;

/**
 * Describes a link found in an email for the interstitial page: the real
 * host the browser would contact (punycode shown next to its decoded form
 * so look-alike domains are visible) and whether it looks suspicious.
 */
class LinkGuard
{
    /**
     * @return array{scheme: string, host: string, display_host: string, punycode_host: string, is_idn: bool, is_ip: bool, has_credentials: bool, url: string}|null
     */
    public function inspect(string $url): ?array
    {
        if (preg_match('#^(https?://\S+|mailto:\S+)$#i', $url) !== 1 || strlen($url) > 2000) {
            return null;
        }

        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);

        if ($scheme === 'mailto') {
            $address = strtolower(rawurldecode((string) strtok((string) ($parts['path'] ?? ''), ',')));
            $host = str_contains($address, '@') ? Str::afterLast($address, '@') : '';

            return $this->describe($scheme, $host, $url, false);
        }

        if (! isset($parts['host']) || $parts['host'] === '') {
            return null;
        }

        return $this->describe($scheme, strtolower($parts['host']), $url, isset($parts['user']) || isset($parts['pass']));
    }

    /**
     * @return array{scheme: string, host: string, display_host: string, punycode_host: string, is_idn: bool, is_ip: bool, has_credentials: bool, url: string}
     */
    private function describe(string $scheme, string $host, string $url, bool $hasCredentials): array
    {
        $host = rtrim($host, '.');
        $ascii = $host !== '' ? (idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $host) : '';
        $unicode = $ascii !== '' ? (idn_to_utf8($ascii, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $ascii) : '';

        return [
            'scheme' => $scheme,
            'host' => $host,
            'display_host' => $unicode,
            'punycode_host' => $ascii,
            'is_idn' => $ascii !== $unicode || str_contains($ascii, 'xn--'),
            'is_ip' => filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false,
            'has_credentials' => $hasCredentials,
            'url' => $url,
        ];
    }
}
