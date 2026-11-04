<?php

namespace App\Support\Verification;

use GdImage;

/**
 * Makes a phone photo easier for Tesseract to read. It produces several
 * temporary variants (different contrast, a black-and-white one, 2x and
 * 3x enlargements, always with a white border so text at the edge is not
 * cut off) and never touches the stored card.
 */
class CardImagePreprocessor
{
    private const MAX_WIDTH = 4200;

    private const BORDER = 40;

    /**
     * Paths of temporary PNG variants, empty when the file is not an
     * image GD can decode. The caller deletes the files.
     *
     * @return list<string>
     */
    public function variants(string $absolutePath): array
    {
        if (! function_exists('imagecreatefromstring')) {
            return [];
        }

        $contents = @file_get_contents($absolutePath);
        $source = $contents === false ? false : @imagecreatefromstring($contents);

        if ($source === false) {
            return [];
        }

        imagefilter($source, IMG_FILTER_GRAYSCALE);

        $paths = [];

        foreach ([
            ['scale' => 2, 'contrast' => -35, 'binary' => false],
            ['scale' => 3, 'contrast' => -55, 'binary' => false],
            ['scale' => 2, 'contrast' => -80, 'binary' => true],
            ['scale' => 3, 'contrast' => 0, 'binary' => false],
        ] as $variant) {
            $path = $this->render($source, $variant['scale'], $variant['contrast'], $variant['binary']);

            if ($path !== null) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    private function render(GdImage $source, int $scale, int $contrast, bool $binary): ?string
    {
        $width = imagesx($source);
        $factor = max(1, min($scale, intdiv(self::MAX_WIDTH, max(1, $width))));
        $scaled = imagescale($source, $width * $factor, -1, IMG_BICUBIC);

        if ($scaled === false) {
            return null;
        }

        if ($contrast !== 0) {
            imagefilter($scaled, IMG_FILTER_CONTRAST, $contrast);
        }

        if ($binary) {
            imagetruecolortopalette($scaled, false, 2);
        }

        $canvas = imagecreatetruecolor(imagesx($scaled) + 2 * self::BORDER, imagesy($scaled) + 2 * self::BORDER);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $scaled, self::BORDER, self::BORDER, 0, 0, imagesx($scaled), imagesy($scaled));

        $path = tempnam(sys_get_temp_dir(), 'idcard').'.png';

        return imagepng($canvas, $path) ? $path : null;
    }
}
