<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Media\Services\ImageInspector;
use App\Jobs\ConvertMediaToWebpJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class MediaUploadController
{
    public function store(Request $request, ImageInspector $inspector): JsonResponse
    {
        $key = (string) config('media.ingest_token');
        if (strlen($key) < 32 || ! hash_equals($key, (string) $request->bearerToken())) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }
        $request->validate(['file' => ['required', 'file', 'max:8192']]);
        $file = $request->file('file');
        $bytes = $file->get();
        try {
            [$image, $mime] = $inspector->decode($bytes);
            unset($image);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
        $disk = Storage::disk();
        $path = 'originals/'.Str::uuid();
        if (! $disk->put($path, $bytes, 'private')) {
            throw new RuntimeException('Original could not be persisted');
        }
        try {
            $id = DB::table('media_assets')->insertGetId(['original_path' => $path, 'mime_type' => $mime,
                'original_bytes' => strlen($bytes), 'webp_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        } catch (Throwable $e) {
            $disk->delete($path);
            throw $e;
        }
        // A failed dispatch leaves a durable pending item for the batch sweeper.
        ConvertMediaToWebpJob::dispatch($id);

        return response()->json(['id' => $id, 'status' => 'accepted', 'mime' => $mime], 202);
    }
}
