<?php

namespace App\Support\Verification;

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
     */
    public function read(string $absolutePath): ?string;
}
