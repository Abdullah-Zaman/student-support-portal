<?php

namespace App\Support\Verification;

use Closure;
use Illuminate\Support\Facades\Log;
use thiagoalessio\TesseractOCR\TesseractOCR;
use Throwable;

/**
 * Runs the Tesseract program (English) in at most three passes — grayscale
 * with page mode 6 (a block of text), black-and-white with mode 6, then
 * grayscale with mode 11 (sparse text) — stopping as soon as the enabled
 * checks match, within a 30-second budget. It returns the outputs joined
 * together so the matcher can look for the best result in all of them. When Tesseract is not installed, or fails,
 * it logs a warning and reports the card as unreadable instead of crashing.
 */
class TesseractCardTextReader implements CardTextReader
{
    /**
     * Passes in order, fastest and most likely first: [variant index, page mode].
     *
     * @var list<array{int, int}>
     */
    private const PASSES = [[0, 6], [1, 6], [0, 11]];

    private const TIME_BUDGET_SECONDS = 30;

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
            foreach (self::PASSES as [$variantIndex, $pageMode]) {
                if (! isset($variants[$variantIndex])) {
                    continue;
                }

                if (microtime(true) - $startedAt > self::TIME_BUDGET_SECONDS) {
                    break;
                }

                $text = trim($this->run($variants[$variantIndex], $pageMode));

                if ($text !== '') {
                    $outputs[] = $text;

                    if ($isEnough !== null && $isEnough(implode(PHP_EOL, $outputs))) {
                        break;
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
