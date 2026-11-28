<?php

use App\Domain\Media\Services\MagicByteValidator;

it('rejects spoofed php payloads disguised as images', function () {
    $validator = new MagicByteValidator;
    expect($validator->detectMime('<?php echo "hack"; ?>'))->toBeNull()
        ->and($validator->detectMime("\xFF\xD8\xFF\xE0"))->toBe('image/jpeg');
});
