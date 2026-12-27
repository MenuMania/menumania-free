<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use RuntimeException;

/**
 * Re-encodes an uploaded picture to a small file before it is stored.
 * Re-encoding also drops EXIF data such as the camera location.
 */
final class ImageCompressor
{
    public const MAX_EDGE = 800;
    public const TARGET_BYTES = 81920;
    private const MAX_PIXELS = 25000000;

    /** @return array{0: string, 1: string} bytes and media type */
    public static function compress(string $contents, string $mediaType): array
    {
        if (!function_exists('imagecreatefromstring')) {
            throw new RuntimeException('The PHP GD extension is required.');
        }
        $info = @getimagesizefromstring($contents);
        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new RuntimeException('The image is invalid or too large.');
        }
        $source = @imagecreatefromstring($contents);
        if ($source === false) {
            throw new RuntimeException('The image cannot be decoded.');
        }

        $source = self::upright($source, $contents, $mediaType);
        $width = imagesx($source);
        $height = imagesy($source);
        $webp = function_exists('imagewebp');
        $edge = self::MAX_EDGE;
        $quality = 78;

        while (true) {
            $scale = min(1.0, $edge / max($width, $height));
            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));
            $target = imagecreatetruecolor($targetWidth, $targetHeight);
            // White background: transparent areas must not turn black.
            imagefill($target, 0, 0, (int) imagecolorallocate($target, 255, 255, 255));
            imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

            ob_start();
            $written = $webp ? imagewebp($target, null, $quality) : imagejpeg($target, null, $quality);
            $encoded = (string) ob_get_clean();
            if (!$written || $encoded === '') {
                throw new RuntimeException('The image cannot be encoded.');
            }

            if (strlen($encoded) <= self::TARGET_BYTES || ($quality <= 50 && $edge <= 320)) {
                return [$encoded, $webp ? 'image/webp' : 'image/jpeg'];
            }
            if ($quality > 50) {
                $quality -= 10;
            } else {
                $edge = (int) ($edge * 0.8);
            }
        }
    }

    /**
     * Phone cameras record rotation in EXIF, which re-encoding would lose.
     *
     * @param resource|\GdImage $image
     * @return resource|\GdImage
     */
    private static function upright($image, string $contents, string $mediaType)
    {
        if ($mediaType !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($contents));
        $angles = [3 => 180, 6 => -90, 8 => 90];
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        if (!isset($angles[$orientation])) {
            return $image;
        }
        $rotated = imagerotate($image, $angles[$orientation], 0);

        return $rotated === false ? $image : $rotated;
    }
}
