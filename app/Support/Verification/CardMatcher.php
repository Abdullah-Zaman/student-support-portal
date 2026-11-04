<?php

namespace App\Support\Verification;

use App\Support\RegistrationNumber;

/**
 * Compares OCR text with a student's account details. The registration
 * number must match exactly once upper-cased with spaces and dashes
 * removed; the name only approximately (case, spaces and punctuation are
 * ignored and the similarity must reach 80 percent).
 */
class CardMatcher
{
    public const NAME_SIMILARITY_PERCENT = 80.0;

    private const REGISTRATION_NUMBER_SHAPE = '/SU\d{2}[A-Z]{2,8}[ME][FS]\d{2}\d{1,4}/';

    public function match(string $text, string $name, string $registrationNo): CardMatch
    {
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R/', $text) ?: []),
            fn (string $line): bool => $line !== '',
        ));

        [$extractedRegistrationNo, $rollMatched] = $this->findRegistrationNo($lines, $registrationNo);
        [$extractedName, $nameMatched] = $this->findName($lines, $name);

        return new CardMatch($extractedName, $extractedRegistrationNo, $nameMatched, $rollMatched);
    }

    public static function normalizeId(string $value): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($value));
    }

    public static function normalizeName(string $value): string
    {
        return (string) preg_replace('/[^A-Z]/', '', strtoupper($value));
    }

    /**
     * @param  list<string>  $lines
     * @return array{0: string|null, 1: bool}
     */
    private function findRegistrationNo(array $lines, string $registrationNo): array
    {
        $expected = self::normalizeId($registrationNo);
        $canonicalExpected = self::canonical($expected);
        $firstSeen = null;

        foreach ($lines as $line) {
            $normalized = self::normalizeId($line);

            if ($expected !== '' && str_contains(self::canonical($normalized), $canonicalExpected)) {
                return [$expected, true];
            }

            $firstSeen ??= RegistrationNumber::find($line)
                ?? RegistrationNumber::find(str_replace(' ', '', $line));

            if ($firstSeen === null && preg_match(self::REGISTRATION_NUMBER_SHAPE, $normalized, $found) === 1) {
                $firstSeen = $found[0];
            }
        }

        if ($expected !== '' && str_contains(self::canonical(self::normalizeId(implode('', $lines))), $canonicalExpected)) {
            return [$expected, true];
        }

        return [$firstSeen, false];
    }

    /**
     * Folds the letters OCR commonly confuses with digits (O/0, I/1, S/5,
     * B/8) together. Only used when comparing registration numbers, so
     * a misread character inside the number does not reject a real card.
     */
    public static function canonical(string $normalizedId): string
    {
        return strtr($normalizedId, ['O' => '0', 'I' => '1', 'S' => '5', 'B' => '8']);
    }

    /**
     * The line (or two or three joined lines, for a name that wraps) that
     * looks most like the name.
     *
     * @param  list<string>  $lines
     * @return array{0: string|null, 1: bool}
     */
    private function findName(array $lines, string $name): array
    {
        $expected = self::normalizeName($name);

        if ($expected === '') {
            return [null, false];
        }

        $bestText = null;
        $bestScore = 0.0;

        foreach ($this->candidates($lines) as $candidate) {
            $score = $this->similarity($expected, self::normalizeName($candidate));

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestText = $candidate;
            }
        }

        return [
            $bestText === null ? null : mb_substr($bestText, 0, 255),
            $bestScore >= self::NAME_SIMILARITY_PERCENT,
        ];
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function candidates(array $lines): array
    {
        $candidates = [];

        foreach ($lines as $index => $line) {
            foreach ([1, 2, 3] as $span) {
                if (isset($lines[$index + $span - 1])) {
                    $candidates[] = implode(' ', array_slice($lines, $index, $span));
                }
            }
        }

        return $candidates;
    }

    /**
     * Similarity of two letter-only strings, as a percentage. When the
     * candidate carries extra text (a label such as "Name:"), the best
     * equally long window of it is compared instead.
     */
    private function similarity(string $expected, string $candidate): float
    {
        if (strlen($candidate) < 3) {
            return 0.0;
        }

        if (str_contains($candidate, $expected)) {
            return 100.0;
        }

        $best = $this->percent($expected, $candidate);
        $length = strlen($expected);

        if (strlen($candidate) > $length + 3) {
            for ($start = 0; $start + $length <= strlen($candidate); $start++) {
                $best = max($best, $this->percent($expected, substr($candidate, $start, $length)));
            }
        }

        return $best;
    }

    private function percent(string $a, string $b): float
    {
        similar_text($a, $b, $percent);

        return $percent;
    }
}
