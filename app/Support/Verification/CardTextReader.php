<?php

namespace App\Support\Verification;

use Closure;

/**
 * Reads the text printed on a photographed ID card.
 */
interface CardTextReader
{
    /**
     * The text found in the image, or null when it cannot be read at all
     * (unreadable picture, or the OCR program is not installed).
     *
     * @param  string  $absolutePath  Full path of the image on disk.
     * @param  Closure(string): bool|null  $isEnough  Called with the text found so far; when it returns true the reader stops trying more passes.
     */
    public function read(string $absolutePath, ?Closure $isEnough = null): ?string;
}
