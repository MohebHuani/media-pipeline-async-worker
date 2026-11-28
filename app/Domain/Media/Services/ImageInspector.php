<?php

declare(strict_types=1);

namespace App\Domain\Media\Services;

use GdImage;
use InvalidArgumentException;

final class ImageInspector
{
    /** @return array{GdImage,string} */
    public function decode(string $bytes): array
    {
        if ($bytes === '' || strlen($bytes) > config('media.max_bytes')) {
            throw new InvalidArgumentException('Image size outside policy');
        }
        $mime = (new MagicByteValidator)->detectMime(substr($bytes, 0, 16));
        $size = @getimagesizefromstring($bytes);
        if (! $mime || ! $size || $size['mime'] !== $mime || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime ||
            max($size[0], $size[1]) > config('media.max_edge') || config('media.max_pixels') < $size[0] * $size[1]) {
            throw new InvalidArgumentException('Invalid image dimensions or format');
        }
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            throw new InvalidArgumentException('Image could not be decoded');
        }

        return [$image, $mime];
    }

    public function orient(GdImage $image, string $bytes): GdImage
    {
        $stream = fopen('php://memory', 'w+b');
        if (! $stream) {
            throw new \RuntimeException('Cannot inspect orientation');
        }
        try {
            fwrite($stream, $bytes);
            rewind($stream);
            $meta = @exif_read_data($stream, 'IFD0');
        } finally {
            fclose($stream);
        }
        $orientation = (int) ($meta['Orientation'] ?? 1);
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $degrees = match ($orientation) {
            3,4 => 180, 5,8 => 90, 6,7 => -90, default => 0
        };
        if ($degrees === 0) {
            return $image;
        }

        return imagerotate($image, $degrees, 0) ?: throw new \RuntimeException('Rotation failed');
    }
}
