<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Media\Services\ImageInspector;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class ConvertMediaToWebpJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public readonly int $mediaAssetId) {}

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('media-'.$this->mediaAssetId))->releaseAfter(15)->expireAfter(80)];
    }

    public function failed(?Throwable $error): void
    {
        DB::table('media_assets')->where('id', $this->mediaAssetId)->where('webp_status', '!=', 'completed')
            ->update(['webp_status' => 'failed', 'updated_at' => now()]);
    }

    public function handle(): void
    {
        $row = DB::table('media_assets')->where('id', $this->mediaAssetId);
        $asset = $row->first();
        if (! $asset || $asset->webp_status === 'completed') {
            return;
        }
        $disk = Storage::disk();
        if ($disk->size($asset->original_path) > config('media.max_bytes')) {
            throw new RuntimeException('Oversized original');
        }
        $bytes = $disk->get($asset->original_path);
        if (! is_string($bytes)) {
            throw new RuntimeException('Missing original');
        }
        $inspector = new ImageInspector;
        [$source,$mime] = $inspector->decode($bytes);
        if ($mime === 'image/jpeg') {
            $source = $inspector->orient($source, $bytes);
        }
        $widths = array_unique(array_map(fn (int $w): int => min($w, imagesx($source)), [480, 960, 1280]));
        $prefix = 'webp/'.$this->mediaAssetId.'/'.Str::uuid();
        $variants = [];
        $total = 0;
        try {
            foreach ($widths as $width) {
                $height = max(1, (int) round(imagesy($source) * $width / imagesx($source)));
                $image = imagecreatetruecolor($width, $height);
                if (! $image) {
                    throw new RuntimeException('Image allocation failed');
                }
                imagealphablending($image, false);
                imagesavealpha($image, true);
                if (! imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source))) {
                    throw new RuntimeException('Resampling failed');
                }
                ob_start();
                try {
                    $ok = imagewebp($image, null, max(1, min(100, (int) config('media.quality'))));
                    $output = ob_get_contents();
                } finally {
                    ob_end_clean();
                    unset($image);
                }
                if (! $ok || ! is_string($output) || $output === '') {
                    throw new RuntimeException('WebP encoding failed');
                }
                $path = "$prefix/$width.webp";
                if (! $disk->put($path, $output, 'private')) {
                    throw new RuntimeException('Variant write failed');
                }
                $variants[$width] = $path;
                $total += strlen($output);
            }
            $published = (clone $row)->where('webp_status', '!=', 'completed')->update(['webp_status' => 'completed',
                'variants' => json_encode($variants, JSON_THROW_ON_ERROR), 'webp_bytes' => $total, 'updated_at' => now()]);
            if (! $published) {
                $disk->deleteDirectory($prefix);
            }
        } catch (Throwable $e) {
            $disk->deleteDirectory($prefix);
            throw $e;
        }
    }
}
