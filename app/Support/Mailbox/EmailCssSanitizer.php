<?php

namespace App\Support\Mailbox;

/**
 * Cleans the CSS of a received email so it can keep its design inside the
 * sandboxed frame. Escapes and comments are resolved first so obfuscated
 * values cannot slip past, at-rules other than @media are removed, url() is
 * dropped unless the user asked for images (and then only http(s) is kept),
 * and any declaration that can run script or fetch resources is blanked.
 */
class EmailCssSanitizer
{
    private const MAX_LENGTH = 200000;

    private const FORBIDDEN = '/expression\s*\(|behaviou?r\s*:|-moz-binding|binding\s*:|javascript\s*:|vbscript\s*:|progid\s*:|@import|image-set\s*\(|(?<![a-z-])image\s*\(|cross-fade\s*\(|element\s*\(|(?<![a-z-])src\s*\(|position\s*:\s*fixed/i';

    /**
     * Number of url() values removed because remote images are not loaded.
     */
    public int $blockedUrls = 0;

    /**
     * @var list<string>
     */
    private array $keptUrls = [];

    public function sanitizeStylesheet(string $css, bool $loadImages): string
    {
        $css = $this->normalise($css);
        $css = $this->removeUnsafeAtRules($css);

        return $this->filter($css, $loadImages);
    }

    public function sanitizeDeclarations(string $css, bool $loadImages): string
    {
        return trim($this->filter($this->normalise($css), $loadImages));
    }

    private function normalise(string $css): string
    {
        $css = substr($css, 0, self::MAX_LENGTH);
        $css = (string) preg_replace_callback(
            '/\\\\([0-9a-f]{1,6})\s?/i',
            static fn (array $match): string => ($code = intval($match[1], 16)) > 0 && $code < 0x80 ? chr($code) : '',
            $css,
        );
        $css = (string) preg_replace('/\/\*.*?(\*\/|$)/s', '', $css);
        $css = str_replace(['\\', '<', '<!--', '-->'], '', $css);

        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $css);
    }

    private function removeUnsafeAtRules(string $css): string
    {
        $out = '';
        $length = strlen($css);

        for ($i = 0; $i < $length; $i++) {
            if ($css[$i] !== '@') {
                $out .= $css[$i];

                continue;
            }

            if (preg_match('/\G@media\b[^{]*prefers-color-scheme\s*:\s*dark/i', $css, $dark, 0, $i) === 1) {
                $i = $this->skipAtRule($css, $i, $length);

                continue;
            }

            if (preg_match('/\G@media\b/i', $css, $match, 0, $i) === 1) {
                $out .= '@media';
                $i += 5;

                continue;
            }

            $i = $this->skipAtRule($css, $i, $length);
        }

        return $out;
    }

    private function skipAtRule(string $css, int $start, int $length): int
    {
        $depth = 0;

        for ($i = $start; $i < $length; $i++) {
            if ($css[$i] === '{') {
                $depth++;
            } elseif ($css[$i] === '}') {
                $depth--;

                if ($depth <= 0) {
                    return $i;
                }
            } elseif ($css[$i] === ';' && $depth === 0) {
                return $i;
            }
        }

        return $length;
    }

    private function filter(string $css, bool $loadImages): string
    {
        $this->keptUrls = [];

        $css = (string) preg_replace_callback(
            '/url\s*\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)]*))\s*\)/i',
            function (array $match) use ($loadImages): string {
                $target = trim((string) ($match[1] ?: ($match[2] ?? '') ?: ($match[3] ?? '')));

                if (! $loadImages || preg_match('#^https?://[^\s"\'()]+$#i', $target) !== 1) {
                    $this->blockedUrls++;

                    return 'none';
                }

                $this->keptUrls[] = $target;

                return '__URL'.(count($this->keptUrls) - 1).'__';
            },
            $css,
        );

        $parts = preg_split('/([;{}])/', $css, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];

        foreach ($parts as $index => $part) {
            if (preg_match(self::FORBIDDEN, $part) === 1) {
                $parts[$index] = '';
            }
        }

        return (string) preg_replace_callback(
            '/__URL(\d+)__/',
            fn (array $match): string => 'url("'.($this->keptUrls[(int) $match[1]] ?? '').'")',
            implode('', $parts),
        );
    }
}
