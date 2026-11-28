<?php

use App\Jobs\ConvertMediaToWebpJob;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['filesystems.default' => 'local', 'media.ingest_token' => str_repeat('t', 32)]);
});

function generatedMedia(string $format): string
{
    $im = imagecreatetruecolor(90, 45);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 30, 55, 80, $format === 'jpeg' ? 0 : 127));
    ob_start();
    match ($format) {
        'jpeg' => imagejpeg($im), 'png' => imagepng($im),'webp' => imagewebp($im)
    };

    return ob_get_clean();
}

it('rejects missing credentials even when the server has no configured key', function () {
    config(['media.ingest_token' => '']);
    $this->postJson('/api/v1/media/upload')->assertUnauthorized();
    expect(DB::table('media_assets')->count())->toBe(0);
});

it('stores an actual private original under a generated name and verifies the decoded webp', function (string $format) {
    $bytes = generatedMedia($format);
    $file = UploadedFile::fake()->createWithContent('user-provided.'.$format, $bytes);
    $res = $this->withToken(str_repeat('t', 32))->postJson('/api/v1/media/upload', ['file' => $file])->assertStatus(202);
    $asset = DB::table('media_assets')->find($res->json('id'));
    expect($asset->original_path)->toMatch('~^originals/[0-9a-f-]{36}$~')->and(Storage::disk()->get($asset->original_path))->toBe($bytes);
    $variants = json_decode($asset->variants, true, flags: JSON_THROW_ON_ERROR);
    $decoded = imagecreatefromstring(Storage::disk()->get($variants[90]));
    expect(imagesx($decoded))->toBe(90)->and(imagesy($decoded))->toBe(45);
    if ($format !== 'jpeg') {
        expect(imagecolorsforindex($decoded, imagecolorat($decoded, 0, 0))['alpha'])->toBe(127);
    }
})->with(['jpeg', 'png', 'webp']);

it('rejects corrupted data and configured dimension and pixel ceilings before persistence', function () {
    $this->withToken(str_repeat('t', 32));
    foreach (['unrecognized', substr(generatedMedia('png'), 0, 19)] as $bytes) {
        $this->postJson('/api/v1/media/upload', ['file' => UploadedFile::fake()->createWithContent('a.png', $bytes)])->assertStatus(422);
    }
    config(['media.max_pixels' => 4000]);
    $this->postJson('/api/v1/media/upload', ['file' => UploadedFile::fake()->createWithContent('a.png', generatedMedia('png'))])->assertStatus(422);
    config(['media.max_pixels' => 8000000, 'media.max_edge' => 89]);
    $this->postJson('/api/v1/media/upload', ['file' => UploadedFile::fake()->createWithContent('a.png', generatedMedia('png'))])->assertStatus(422);
    expect(Storage::disk()->allFiles())->toBe([]);
});

it('rotates a camera JPEG before encoding without copying its EXIF marker', function () {
    $jpeg = generatedMedia('jpeg');
    $metadata = "Exif\0\0II".pack('vVv', 42, 8, 1).pack('vvVv', 274, 3, 1, 6)."\0\0".pack('V', 0);
    $jpeg = substr($jpeg, 0, 2)."\xff\xe1".pack('n', 2 + strlen($metadata)).$metadata.substr($jpeg, 2);
    $res = $this->withToken(str_repeat('t', 32))->postJson('/api/v1/media/upload', ['file' => UploadedFile::fake()->createWithContent('camera.jpg', $jpeg)])->assertStatus(202);
    $row = DB::table('media_assets')->find($res->json('id'));
    $paths = json_decode($row->variants, true, flags: JSON_THROW_ON_ERROR);
    $out = Storage::disk()->get($paths[45]);
    expect(getimagesizefromstring($out)[1])->toBe(90)->and(str_contains($out, 'Exif'))->toBeFalse();
});

it('dry runs real records; queues eligible work and retries a failed item on request', function () {
    Queue::fake();
    foreach (['completed', 'failed', 'pending'] as $status) {
        DB::table('media_assets')->insert(['original_path' => 'originals/'.$status, 'mime_type' => 'image/jpeg', 'original_bytes' => 100, 'webp_status' => $status]);
    }
    $this->artisan('media:optimize-batch', ['--dry-run' => true, '--chunk' => 1])->expectsOutput('DRY-RUN: 1')->assertSuccessful();
    Queue::assertNothingPushed();
    $this->artisan('media:optimize-batch', ['--chunk' => 1, '--retry-failed' => true])->expectsOutput('QUEUED: 2')->assertSuccessful();
    Queue::assertPushed(ConvertMediaToWebpJob::class, 2);
});
