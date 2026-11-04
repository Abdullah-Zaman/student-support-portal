<?php

namespace App\Support\Verification;

use Closure;
use Illuminate\Support\Facades\Log;
use thiagoalessio\TesseractOCR\TesseractOCR;
use Throwable;

/**
 * Runs the Tesseract program (English) on several preprocessed copies of
 * the card, each in page modes 6 (a block of text) and 11 (sparse text),
 * and returns every output joined together so the matcher can look for the
 * best result in all of them. When Tesseract is not installed, or fails,
 * it logs a warning and reports the card as unreadable instead of crashing.
 */
class TesseractCardTextReader implements CardTextReader
{
    /**
     * @var list<int>
     */
    private const PAGE_MODES = [6, 11];

    private const TIME_BUDGET_SECONDS = 120;

    public function __construct(private readonly CardImagePreprocessor $preprocessor) {}

    public function read(string $absolutePath, ?Closure $isEnough = null): ?string
    {
        $variants = $this->preprocessor->variants($absolutePath);

        if ($variants === []) {
            Log::warning('ID card could not be decoded as an image, so it was not read.');

            return null;
        }

        $outputs = [];
        $startedAt = microtime(true);

        try {
            foreach ($variants as $variant) {
                foreach (self::PAGE_MODES as $pageMode) {
                    if (microtime(true) - $startedAt > self::TIME_BUDGET_SECONDS) {
                        break 2;
                    }

                    $text = trim($this->run($variant, $pageMode));

                    if ($text !== '') {
                        $outputs[] = $text;

                        if ($isEnough !== null && $isEnough(implode(PHP_EOL, $outputs))) {
                            break 2;
                        }
                    }
                }
            }
        } catch (Throwable $exception) {
            Log::warning('ID card OCR is not available or failed: '.$exception->getMessage());
        } finally {
            foreach ($variants as $variant) {
                @unlink($variant);
            }
        }

        return $outputs === [] ? null : implode("\n", $outputs);
    }

    private function run(string $imagePath, int $pageMode): string
    {
        $ocr = new TesseractOCR($imagePath);

        if (filled(config('students.tesseract_path'))) {
            $ocr->executable((string) config('students.tesseract_path'));
        }

        // The library builds its options through __call.
        $ocr->__call('lang', ['eng']);
        $ocr->__call('psm', [$pageMode]);

        return (string) $ocr->run(30);
    }
}
