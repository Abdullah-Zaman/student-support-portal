<?php

namespace App\Support\Verification;

/**
 * Makes a phone photo easier for Tesseract to read: grayscale, enlarged
 * to a workable width and with more contrast. Works on a temporary copy
 * and never touches the stored card.
 */
class CardImagePreprocessor
{
    private const TARGET_WIDTH = 2000;

    private const MAX_WIDTH = 3200;

    /**
     * Path of a prepared temporary PNG, or null when the file is not an
     * image GD can decode. The caller deletes the file.
     */
    public function prepare(string $absolutePath): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $contents = @file_get_contents($absolutePath);
        $image = $contents === false ? false : @imagecreatefromstring($contents);

        if ($image === false) {
            return null;
        }

        imagefilter($image, IMG_FILTER_GRAYSCALE);

        $width = imagesx($image);

        if ($width < self::TARGET_WIDTH) {
            $scaled = imagescale($image, min(self::MAX_WIDTH, $width * 2), -1, IMG_BICUBIC);

            if ($scaled !== false) {
                $image = $scaled;
            }
        }

        imagefilter($image, IMG_FILTER_CONTRAST, -35);

        $temporaryPath = tempnam(sys_get_temp_dir(), 'idcard').'.png';
        $written = imagepng($image, $temporaryPath);

        return $written ? $temporaryPath : null;
    }
}
