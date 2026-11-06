<?php

namespace App\Support\Mailbox;

/**
 * Splits a plain-text email into what the sender wrote and the earlier
 * text it quotes ("On … wrote:", "> …", "-----Original Message-----"), so
 * the quoted part can sit behind a "..." toggle.
 */
final class QuotedTextSplitter
{
    /**
     * @return array{visible: string, quoted: string}
     */
    public static function split(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = explode("\n", $text);

        foreach ($lines as $index => $line) {
            if (! self::startsQuote($lines, $index)) {
                continue;
            }

            $visible = rtrim(implode("\n", array_slice($lines, 0, $index)));

            if ($visible === '') {
                break;
            }

            return ['visible' => $visible, 'quoted' => trim(implode("\n", array_slice($lines, $index)), "\n")];
        }

        return ['visible' => trim($text), 'quoted' => ''];
    }

    /**
     * @param  list<string>  $lines
     */
    private static function startsQuote(array $lines, int $index): bool
    {
        $line = $lines[$index];

        if (preg_match('/^\s*-{2,}\s*Original Message\s*-{2,}\s*$/i', $line) === 1 || str_starts_with(ltrim($line), '>')) {
            return true;
        }

        if (preg_match('/^\s*On\b.{3,300}$/', $line) !== 1) {
            return false;
        }

        $joined = $line.' '.($lines[$index + 1] ?? '');

        return preg_match('/\bwrote:\s*$/i', rtrim($line)) === 1 || preg_match('/^\s*On\b.{3,300}\bwrote:\s*$/i', $joined) === 1;
    }
}
