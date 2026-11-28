<?php

use App\Jobs\ConvertMediaToWebpJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('publishes only distinct real widths, validates height and mime, and preserves the manifest on repeated delivery', function () {
    Storage::fake('local');
    config(['filesystems.default' => 'local']);
    $im = imagecreatetruecolor(640, 320);
    ob_start();
    imagepng($im);
    $bytes = ob_get_clean();
    Storage::disk()->put('originals/test.png', $bytes);
    $id = DB::table('media_assets')->insertGetId(['original_path' => 'originals/test.png', 'mime_type' => 'image/png', 'original_bytes' => strlen($bytes), 'webp_status' => 'pending']);
    $job = new ConvertMediaToWebpJob($id);
    $job->handle();
    $asset = DB::table('media_assets')->find($id);
    expect($asset->webp_status)->toBe('completed');
    $manifest = json_decode($asset->variants, true, flags: JSON_THROW_ON_ERROR);
    expect(array_keys($manifest))->toBe([480, 640]);
    foreach ($manifest as $w => $path) {
        $size = getimagesizefromstring(Storage::disk()->get($path));
        expect($size['mime'])->toBe('image/webp')->and($size[0])->toBe($w)->and($size[1])->toBe(intdiv($w, 2));
    }
    $job->handle();
    expect(DB::table('media_assets')->find($id)->variants)->toBe($asset->variants)
        ->and(Storage::disk()->allFiles('webp'))->toHaveCount(2)
        ->and(Storage::disk()->get('originals/test.png'))->toBe($bytes);
});
