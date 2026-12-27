<?php

declare(strict_types=1);

use MenuMania\Free\Host\ImageCompressor;

require dirname(__DIR__) . '/bootstrap.php';

function compressorAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Random noise is the hardest case for the size target.
mt_srand(1);
$image = imagecreatetruecolor(2400, 1600);
for ($x = 0; $x < 2400; $x += 4) {
    for ($y = 0; $y < 1600; $y += 4) {
        imagefilledrectangle($image, $x, $y, $x + 3, $y + 3, mt_rand(0, 0xFFFFFF));
    }
}
ob_start();
imagejpeg($image, null, 95);
$original = (string) ob_get_clean();

[$bytes, $type] = ImageCompressor::compress($original, 'image/jpeg');
$info = getimagesizefromstring($bytes);
compressorAssert(strlen($bytes) <= ImageCompressor::TARGET_BYTES, 'Compressed image exceeds the size target.');
compressorAssert(strlen($bytes) < strlen($original), 'Compressed image must be smaller.');
compressorAssert($info !== false && max($info[0], $info[1]) <= ImageCompressor::MAX_EDGE, 'Edge limit not applied.');
compressorAssert($info['mime'] === $type, 'Media type must match the bytes.');

$rejected = false;
try {
    ImageCompressor::compress('not an image', 'image/png');
} catch (RuntimeException $exception) {
    $rejected = true;
}
compressorAssert($rejected, 'Invalid bytes must be rejected.');

echo "Image compressor tests passed.\n";
