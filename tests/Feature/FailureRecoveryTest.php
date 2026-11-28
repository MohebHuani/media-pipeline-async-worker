<?php

use App\Jobs\ConvertMediaToWebpJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

it('rejects invalid batch bounds and queues only eligible assets beyond the cursor', function () {
    Queue::fake();
    $this->artisan('media:optimize-batch', ['--chunk' => 0])->assertExitCode(2);
    $this->artisan('media:optimize-batch', ['--after' => -1])->assertExitCode(2);
    foreach (['pending', 'failed', 'completed'] as $state) {
        $ids[$state] = DB::table('media_assets')->insertGetId(['original_path' => "originals/$state.png", 'mime_type' => 'image/png', 'original_bytes' => 10, 'webp_status' => $state]);
    }
    $this->artisan('media:optimize-batch', ['--after' => $ids['pending'], '--retry-failed' => true])->assertSuccessful();
    Queue::assertPushed(ConvertMediaToWebpJob::class, 1);
    Queue::assertPushed(ConvertMediaToWebpJob::class, fn ($job) => $job->mediaAssetId === $ids['failed']);
});

it('rejects oversized stored originals and never overwrites a completed status on failure', function () {
    Storage::fake('local');
    config(['filesystems.default' => 'local', 'media.max_bytes' => 8]);
    Storage::disk()->put('originals/large.png', str_repeat('x', 9));
    $id = DB::table('media_assets')->insertGetId(['original_path' => 'originals/large.png', 'mime_type' => 'image/png', 'original_bytes' => 9, 'webp_status' => 'pending']);
    $job = new ConvertMediaToWebpJob($id);
    expect(fn () => $job->handle())->toThrow(RuntimeException::class, 'Oversized original');
    $job->failed(new RuntimeException('fixture'));
    expect(DB::table('media_assets')->where('id', $id)->value('webp_status'))->toBe('failed');
    DB::table('media_assets')->where('id', $id)->update(['webp_status' => 'completed']);
    $job->failed(new RuntimeException('late failure'));
    expect(DB::table('media_assets')->where('id', $id)->value('webp_status'))->toBe('completed')
        ->and(Storage::disk()->allFiles('webp'))->toBeEmpty();
});
