<?php

use App\Jobs\ConvertMediaToWebpJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('removes partial variants when a later storage write fails and permits a clean retry', function () {
    $real = Storage::fake('local');
    config(['filesystems.default' => 'local']);
    $image = imagecreatetruecolor(640, 320);
    ob_start();
    imagepng($image);
    $bytes = ob_get_clean();
    $real->put('originals/fixture.png', $bytes);
    $id = DB::table('media_assets')->insertGetId(['original_path' => 'originals/fixture.png', 'mime_type' => 'image/png', 'original_bytes' => strlen($bytes), 'webp_status' => 'pending']);
    $disk = Mockery::mock($real)->makePartial();
    $writes = 0;
    $disk->shouldReceive('put')->twice()->andReturnUsing(function ($path, $contents, $options) use ($real, &$writes) {
        return ++$writes === 1 ? $real->put($path, $contents, $options) : false;
    });
    Storage::shouldReceive('disk')->once()->andReturn($disk);
    $job = new ConvertMediaToWebpJob($id);
    expect(fn () => $job->handle())->toThrow(RuntimeException::class, 'Variant write failed');
    expect($real->allFiles('webp'))->toBeEmpty()
        ->and($real->get('originals/fixture.png'))->toBe($bytes)
        ->and(DB::table('media_assets')->find($id)->webp_status)->toBe('pending');
    Storage::shouldReceive('disk')->once()->andReturn($real);
    $job->handle();
    expect(DB::table('media_assets')->find($id)->webp_status)->toBe('completed')
        ->and($real->allFiles('webp'))->toHaveCount(2);
});
