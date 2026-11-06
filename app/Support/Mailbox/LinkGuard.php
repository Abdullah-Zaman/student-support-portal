<?php

namespace App\Support\Mailbox;

use Illuminate\Support\Str;

/**
 * Describes a link found in an email for the interstitial page: the real
 * host the browser would contact (punycode shown next to its decoded form
 * so look-alike domains are visible) and whether it looks suspicious.
 *
 * Anything that PHP and a browser could read differently (backslashes,
 * embedded login details, control or invisible characters, odd hosts) is
 * rejected. The returned url is rebuilt from the parsed parts and is the
 * only address the page shows and opens.
 */
class LinkGuard
{
    /**
     * @return array{scheme: string, host: string, display_host: string, punycode_host: string, is_idn: bool, is_ip: bool, url: string}|null
     */
    public function inspect(string $url): ?array
    {
        if (strlen($url) > 2000 || preg_match('#^(https?://|mailto:)\S+$#i', $url) !== 1 || preg_match('/[\p{C}\p{Z}\\\\]/u', $url) === 1) {
            return null;
        }

        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);

        return $scheme === 'mailto' ? $this->inspectMailto($parts) : $this->inspectWebLink($url, $scheme, $parts);
    }

    /**
     * @param  array<string, int|string>  $parts
     * @return array{scheme: string, host: string, display_host: string, punycode_host: string, is_idn: bool, is_ip: bool, url: string}|null
     */
    private function inspectWebLink(string $url, string $scheme, array $parts): ?array
    {
        $afterScheme = (string) preg_replace('#^[a-z]+://#i', '', $url);
        $authority = substr($afterScheme, 0, strcspn($afterScheme, '/?#'));

        if (isset($parts['user']) || isset($parts['pass']) || str_contains($authority, '@') || ! isset($parts['host']) || $parts['host'] === '') {
            return null;
        }

        $host = rtrim(strtolower((string) $parts['host']), '.');
        $isIp = filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false;
        $ascii = $isIp ? $host : idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

        if ($ascii === false || $ascii === '') {
            return null;
        }

        if (! $isIp && preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/D', $ascii) !== 1) {
            return null;
        }

        $normalised = $scheme.'://'.$ascii
            .(isset($parts['port']) ? ':'.$parts['port'] : '')
            .($parts['path'] ?? '')
            .(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');

        return $this->describe($scheme, $ascii, $normalised, $isIp);
    }

    /**
     * Only the first recipient and an optional subject are kept; cc, bcc and
     * body headers are dropped.
     *
     * @param  array<string, int|string>  $parts
     * @return array{scheme: string, host: string, display_host: string, punycode_host: string, is_idn: bool, is_ip: bool, url: string}|null
     */
    private function inspectMailto(array $parts): ?array
    {
        $address = strtolower(rawurldecode((string) strtok((string) ($parts['path'] ?? ''), ',')));

        if (preg_match("/^[a-z0-9._%+'-]+@[a-z0-9.-]+\\.[a-z]{2,}$/", $address) !== 1) {
            return null;
        }

        parse_str((string) ($parts['query'] ?? ''), $query);
        $subject = is_string($query['subject'] ?? null) ? $query['subject'] : '';
        $normalised = 'mailto:'.$address.($subject !== '' ? '?subject='.rawurlencode($subject) : '');

        return $this->describe('mailto', Str::afterLast($address, '@'), $normalised, false);
    }

    /**
     * @return array{scheme: string, host: string, display_host: string, punycode_host: string, is_idn: bool, is_ip: bool, url: string}
     */
    private function describe(string $scheme, string $host, string $url, bool $isIp): array
    {
        $unicode = (string) (idn_to_utf8($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $host);

        return [
            'scheme' => $scheme,
            'host' => $host,
            'display_host' => $unicode,
            'punycode_host' => $host,
            'is_idn' => $host !== $unicode || str_contains($host, 'xn--'),
            'is_ip' => $isIp,
            'url' => $url,
        ];
    }
}
