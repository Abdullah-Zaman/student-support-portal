<?php

namespace App\Support\Verification;

use Illuminate\Support\Facades\Log;
use thiagoalessio\TesseractOCR\TesseractOCR;
use Throwable;

/**
 * Runs the Tesseract program (English) on a preprocessed copy of the card.
 * When Tesseract is not installed, or fails for any reason, it logs a
 * warning and reports the card as unreadable instead of crashing.
 */
class TesseractCardTextReader implements CardTextReader
{
    public function __construct(private readonly CardImagePreprocessor $preprocessor) {}

    public function read(string $absolutePath): ?string
    {
        $prepared = $this->preprocessor->prepare($absolutePath);

        if ($prepared === null) {
            Log::warning('ID card could not be decoded as an image, so it was not read.');

            return null;
        }

        try {
            $ocr = new TesseractOCR($prepared);

            if (filled(config('students.tesseract_path'))) {
                $ocr->executable((string) config('students.tesseract_path'));
            }

            // The library builds its options through __call; "lang" is the English language option.
            $ocr->__call('lang', ['eng']);

            $text = trim((string) $ocr->run(60));

            return $text === '' ? null : $text;
        } catch (Throwable $exception) {
            Log::warning('ID card OCR is not available or failed: '.$exception->getMessage());

            return null;
        } finally {
            @unlink($prepared);
        }
    }
}
