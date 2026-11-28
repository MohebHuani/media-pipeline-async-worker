<?php

declare(strict_types=1);

namespace App\Domain\Media\Services;

final class MagicByteValidator
{
    public function detectMime(string $binaryPrefix): ?string
    {
        if (str_starts_with($binaryPrefix, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }
        if (str_starts_with($binaryPrefix, "\x89PNG\r\n\x1A\n")) {
            return 'image/png';
        }
        if (substr($binaryPrefix, 0, 4) === 'RIFF' && substr($binaryPrefix, 8, 4) === 'WEBP') {
            return 'image/webp';
        }

        return null;
    }
}
