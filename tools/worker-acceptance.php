<?php

declare(strict_types=1);

use App\Jobs\ConvertMediaToWebpJob;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';
$root = dirname(__DIR__);
$mode = $argv[1] ?? 'benchmark';
function check(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}
if ($mode === 'worker') {
    register_shutdown_function(function () {
        echo 'PEAK_BYTES='.memory_get_peak_usage(true).PHP_EOL;
    });
    $argv = [__FILE__, 'queue:work', 'database', '--once', '--sleep=0', '--no-interaction'];
    $app = require $root.'/bootstrap/app.php';
    exit($app->handleCommand(new ArgvInput($argv)));
}
if ($mode === 'reserve') {
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    check(Queue::connection('database')->pop() !== null, 'No job to reserve');
    exit(0); // Worker stops after reservation without acknowledging the job.
}
$dir = $root.'/storage/acceptance/'.bin2hex(random_bytes(8));
mkdir($dir, 0700, true);
mkdir($dir.'/framework/cache/data', 0700, true);
touch($dir.'/acceptance.sqlite');
$env = ['DB_URL' => '', 'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $dir.'/acceptance.sqlite', 'CACHE_STORE' => 'file', 'SESSION_DRIVER' => 'array',
    'QUEUE_CONNECTION' => 'database', 'DB_QUEUE_RETRY_AFTER' => '2', 'FILESYSTEM_DISK' => 'local', 'LOG_CHANNEL' => 'stderr',
    'LARAVEL_STORAGE_PATH' => $dir];
foreach ($env as $k => $v) {
    putenv($k.'='.$v);
    $_SERVER[$k] = $_ENV[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
check(DB::connection()->getDatabaseName() === $env['DB_DATABASE'], 'Database isolation failed');
check(str_starts_with(Storage::disk()->path(''), $dir), 'Storage isolation failed');
check(Artisan::call('migrate', ['--force' => true]) === 0, 'Migration failed');
$peak = 0;
$child = function (string $action = 'worker') use ($root, $env, &$peak) {
    $p = new Process([PHP_BINARY, __FILE__, $action], $root, $env, null, 120);
    $p->mustRun();
    if ($action === 'worker') {
        check(preg_match('/PEAK_BYTES=(\d+)/', $p->getOutput(), $m) === 1, 'Worker peak missing');
        $peak = max($peak, (int) $m[1]);
    }
};
$asset = function (string $format, int $width, int $height, int $number): int {
    $im = imagecreatetruecolor($width, $height);
    imagesavealpha($im, true);
    imagealphablending($im, false);
    for ($y = 0; $y < $height; $y++) {
        $c = imagecolorallocatealpha($im, ($y + $number) % 256, ($y * 3) % 256, ($y * 7) % 256, $format === 'png' && $y < 20 ? 100 : 0);
        imageline($im, 0, $y, $width - 1, $y, $c);
    }
    ob_start();
    match ($format) {
        'jpeg' => imagejpeg($im, null, 88),'png' => imagepng($im),'webp' => imagewebp($im, null, 90)
    };
    $bytes = ob_get_clean();
    $path = 'originals/'.bin2hex(random_bytes(16));
    check(Storage::put($path, $bytes, 'private'), 'Cannot write original');

    return DB::table('media_assets')->insertGetId(['original_path' => $path, 'mime_type' => 'image/'.$format, 'original_bytes' => strlen($bytes), 'webp_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
};
$fixture = [['jpeg', 1600, 900], ['png', 1000, 500], ['webp', 640, 360], ['jpeg', 320, 240]];
$rows = [];
$ids = [];
foreach ($fixture as $i => [$fmt,$w,$h]) {
    $ids[] = $id = $asset($fmt, $w, $h, $i);
    ConvertMediaToWebpJob::dispatch($id);
}
$t = hrtime(true);
foreach ($ids as $id) {
    $child();
}
$seconds = (hrtime(true) - $t) / 1e9;
foreach ($ids as $i => $id) {
    $a = DB::table('media_assets')->find($id);
    check($a->webp_status === 'completed', 'Missing completion');
    $variants = json_decode($a->variants, true, 512, JSON_THROW_ON_ERROR);
    [$fmt,$w,$h] = $fixture[$i];
    foreach ($variants as $width => $path) {
        $bytes = Storage::get($path);
        [$actual,$height,$type] = getimagesizefromstring($bytes);
        check($actual === $width && $actual <= $w && $height === max(1, (int) round($h * $width / $w)) && $type === IMAGETYPE_WEBP, 'Unexpected variant dimensions or MIME');
        $decoded = imagecreatefromstring($bytes);
        check($decoded !== false, 'Unreadable output');
        if ($fmt === 'png') {
            check(imagecolorsforindex($decoded, imagecolorat($decoded, 0, 0))['alpha'] > 0, 'Lost transparency');
        }
    }
    $rows[] = ['mime' => $fmt, 'width' => $w, 'height' => $h, 'source_bytes' => $a->original_bytes, 'all_variants_bytes' => $a->webp_bytes, 'variants' => count($variants)];
}
$first = DB::table('media_assets')->find($ids[0]);
ConvertMediaToWebpJob::dispatch($ids[0]);
$child();
check(DB::table('media_assets')->find($ids[0])->variants === $first->variants, 'Duplicate republished manifest');
$id = $asset('jpeg', 640, 480, 7);
$path = DB::table('media_assets')->find($id)->original_path;
$original = Storage::get($path);
Storage::delete($path);
ConvertMediaToWebpJob::dispatch($id);
$child();
$job = DB::table('jobs')->first();
check($job && (int) $job->attempts === 1 && $job->reserved_at === null && $job->available_at > time(), 'Missing delayed retry');
check(DB::table('media_assets')->find($id)->variants === null, 'Failure published manifest');
Storage::put($path, $original, 'private');
sleep(max(0, $job->available_at - time() + 1));
$child();
check(DB::table('media_assets')->find($id)->webp_status === 'completed', 'Retry failed');
$id = $asset('webp', 320, 240, 8);
ConvertMediaToWebpJob::dispatch($id);
$child('reserve');
check(DB::table('jobs')->whereNotNull('reserved_at')->count() === 1, 'Reservation absent');
sleep(3);
$child();
check(DB::table('media_assets')->find($id)->webp_status === 'completed' && DB::table('jobs')->count() === 0, 'Abandoned reservation not recovered');
$in = array_sum(array_column($rows, 'source_bytes'));
$out = array_sum(array_column($rows, 'all_variants_bytes'));
echo json_encode(['backend' => 'SQLite database queue / file cache locks / private local disk', 'fixtures' => $rows,
    'wall_s_including_four_worker_startups' => $seconds, 'assets_per_second' => count($rows) / $seconds, 'peak_php_allocator_bytes_per_worker' => $peak,
    'output_to_input_bytes_ratio' => $out / $in, 'input_bytes' => $in, 'all_variant_bytes' => $out, 'duplicate' => 'PASS', 'missing_original_backoff_retry' => 'PASS',
    'abandoned_reservation_recovery' => 'PASS', 'alpha_and_decoder_integrity' => 'PASS'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
(new Filesystem)->deleteDirectory($dir);
