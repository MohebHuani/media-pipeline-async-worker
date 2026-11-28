<?php

declare(strict_types=1);

use App\Jobs\ConvertMediaToWebpJob;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';

function gate(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

try {
    gate(getenv('GITHUB_ACTIONS') === 'true' && getenv('APP_ENV') === 'testing' && getenv('DB_HOST') === '127.0.0.1' && getenv('DB_DATABASE') === 'portfolio_ci' && getenv('REDIS_HOST') === '127.0.0.1' && extension_loaded('redis'), 'Requires isolated CI services.');
    $root = dirname(__DIR__);
    $tag = 'ci-media-'.bin2hex(random_bytes(8));
    foreach (['REDIS_PREFIX' => $tag.':', 'CACHE_PREFIX' => $tag.':cache:', 'REDIS_QUEUE' => $tag, 'QUEUE_CONNECTION' => 'redis', 'CACHE_STORE' => 'redis', 'FILESYSTEM_DISK' => 'local'] as $k => $v) {
        putenv($k.'='.$v);
        $_SERVER[$k] = $_ENV[$k] = $v;
    }
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    gate(DB::getDriverName() === 'mysql' && DB::getDatabaseName() === 'portfolio_ci' && config('queue.default') === 'redis' && config('cache.default') === 'redis', 'Unexpected runtime');

    $ids = [];
    $workers = [];
    $queue = (string) config('queue.connections.redis.queue');
    for ($i = 0; $i < 9; $i++) {
        $im = imagecreatetruecolor(640, 320);
        $color = imagecolorallocate($im, 20 * $i, 130, 190);
        imagefill($im, 0, 0, $color);
        ob_start();
        imagepng($im);
        $bytes = ob_get_clean();
        $path = 'originals/'.Str::uuid();
        gate(is_string($bytes) && Storage::disk()->put($path, $bytes, 'private'), 'Fixture storage failed');
        $id = DB::table('media_assets')->insertGetId(['original_path' => $path, 'mime_type' => 'image/png', 'original_bytes' => strlen($bytes), 'webp_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $ids[] = $id;
        ConvertMediaToWebpJob::dispatch($id);
    }
    gate(Queue::connection('redis')->size($queue) === 9, 'Queue seed failed');
    for ($i = 0; $i < 3; $i++) {
        $p = new Process([PHP_BINARY, 'artisan', 'queue:work', 'redis', '--queue='.$queue, '--max-jobs=3', '--max-time=90', '--sleep=1', '--no-interaction'], $root, null, null, 120);
        $workers[] = $p;
        $p->start();
    }
    $counts = [];
    foreach ($workers as $p) {
        gate($p->wait() === 0, 'Worker process failed');
        preg_match_all('/\bDONE\b/', $p->getOutput(), $matches);
        $counts[] = count($matches[0]);
    }
    gate($counts === [3, 3, 3] && Queue::connection('redis')->size($queue) === 0, 'Workers did not drain the queue');
    $manifests = [];
    foreach ($ids as $id) {
        $asset = DB::table('media_assets')->find($id);
        gate($asset && $asset->webp_status === 'completed', 'Asset incomplete');
        $variants = json_decode($asset->variants, true, 512, JSON_THROW_ON_ERROR);
        gate(count($variants) > 0, 'No variants');
        foreach ($variants as $width => $path) {
            $bytes = Storage::disk()->get($path);
            $info = getimagesizefromstring($bytes);
            gate($info && $info[0] === (int) $width && $info[0] <= 640 && $info[2] === IMAGETYPE_WEBP && imagecreatefromstring($bytes) !== false, 'Invalid WebP');
        }
        $manifests[$id] = $asset->variants;
    }
    ConvertMediaToWebpJob::dispatch($ids[0]);
    $p = new Process([PHP_BINARY, 'artisan', 'queue:work', 'redis', '--queue='.$queue, '--once', '--sleep=0', '--no-interaction'], $root, null, null, 60);
    $p->mustRun();
    gate(DB::table('media_assets')->find($ids[0])->variants === $manifests[$ids[0]] && Queue::connection('redis')->size($queue) === 0, 'Duplicate changed manifest');
    // Induce a terminal missing-original failure on an isolated fixture, then restore and redrive.
    $source = DB::table('media_assets')->find($ids[0]);
    $originalBytes = Storage::disk()->get($source->original_path);
    gate(is_string($originalBytes), 'Original fixture unavailable');
    $missingPath = 'originals/'.Str::uuid();
    $recoverId = DB::table('media_assets')->insertGetId(['original_path' => $missingPath, 'mime_type' => 'image/png', 'original_bytes' => strlen($originalBytes), 'webp_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    $failedBefore = DB::table('failed_jobs')->count();
    $job = new ConvertMediaToWebpJob($recoverId);
    $job->tries = 1;
    dispatch($job);
    $run = fn () => (new Process([PHP_BINARY, 'artisan', 'queue:work', 'redis', '--queue='.$queue, '--once', '--sleep=0', '--no-interaction'], $root, null, null, 60))->mustRun();
    $run();
    gate(DB::table('media_assets')->find($recoverId)->webp_status === 'failed' && DB::table('failed_jobs')->count() === $failedBefore + 1 && Queue::connection('redis')->size($queue) === 0, 'Terminal media failure was not retained');
    gate(Storage::disk()->put($missingPath, $originalBytes, 'private'), 'Fixture restore failed');
    (new Process([PHP_BINARY, 'artisan', 'media:optimize-batch', '--retry-failed', '--after='.max($ids), '--no-interaction'], $root, null, null, 30))->mustRun();
    gate(Queue::connection('redis')->size($queue) === 1, 'Media redrive not queued');
    $run();
    $recovered = DB::table('media_assets')->find($recoverId);
    gate($recovered->webp_status === 'completed' && Queue::connection('redis')->size($queue) === 0 && Storage::disk()->get($missingPath) === $originalBytes, 'Media redrive failed');
    foreach (json_decode($recovered->variants, true, 512, JSON_THROW_ON_ERROR) as $width => $path) {
        $info = getimagesizefromstring(Storage::disk()->get($path));
        gate($info && $info[0] === (int) $width && $info[2] === IMAGETYPE_WEBP, 'Recovered variant invalid');
    }
    echo json_encode(['status' => 'PASS', 'terminal_failure_retained' => true, 'redrive_completed' => true, 'workers' => 3, 'jobs_per_worker' => $counts, 'assets' => count($ids), 'duplicate_manifest_unchanged' => true, 'backend' => 'MySQL, Redis queue and Redis locks'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
    $rc = 0;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage().PHP_EOL);
    $rc = 1;
} finally {
    foreach ($workers ?? [] as $p) {
        if ($p->isRunning()) {
            $p->stop(1);
        }
    }
}
exit($rc);
