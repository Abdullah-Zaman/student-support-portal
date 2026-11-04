<?php

namespace App\Support\Verification;

use GdImage;

/**
 * Makes a phone photo easier for Tesseract to read. The photo is first
 * resized to about 1600 px wide (large phone photos are scaled down, only
 * small ones are scaled up), then two temporary variants are produced:
 * grayscale with extra contrast, and black-and-white. Both get a white
 * border so text at the edge is not cut off. The stored card is never
 * touched.
 */
class CardImagePreprocessor
{
    public const TARGET_WIDTH = 1600;

    private const BORDER = 40;

    /**
     * Paths of temporary PNG variants (index 0: grayscale + contrast,
     * index 1: black-and-white), empty when the file is not an image GD
     * can decode. The caller deletes the files.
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

        $resized = imagescale($source, self::TARGET_WIDTH, -1, IMG_BICUBIC);

        if ($resized === false) {
            return [];
        }

        imagefilter($resized, IMG_FILTER_GRAYSCALE);

        $paths = [];

        foreach ([
            ['contrast' => -35, 'binary' => false],
            ['contrast' => -80, 'binary' => true],
        ] as $variant) {
            $path = $this->render($resized, $variant['contrast'], $variant['binary']);

            if ($path !== null) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    private function render(GdImage $resized, int $contrast, bool $binary): ?string
    {
        $copy = imagecreatetruecolor(imagesx($resized), imagesy($resized));
        imagecopy($copy, $resized, 0, 0, 0, 0, imagesx($resized), imagesy($resized));

        imagefilter($copy, IMG_FILTER_CONTRAST, $contrast);

        if ($binary) {
            imagetruecolortopalette($copy, false, 2);
        }

        $canvas = imagecreatetruecolor(imagesx($copy) + 2 * self::BORDER, imagesy($copy) + 2 * self::BORDER);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $copy, self::BORDER, self::BORDER, 0, 0, imagesx($copy), imagesy($copy));

        $path = tempnam(sys_get_temp_dir(), 'idcard').'.png';

        return imagepng($canvas, $path) ? $path : null;
    }
}
