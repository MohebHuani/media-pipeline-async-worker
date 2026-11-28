<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\ConvertMediaToWebpJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class OptimizeMediaBatchCommand extends Command
{
    protected $signature = 'media:optimize-batch {--chunk=100} {--after=0} {--retry-failed} {--dry-run}';

    protected $description = 'Queue unfinished media assets in bounded chunks';

    public function handle(): int
    {
        $size = filter_var($this->option('chunk'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
        $after = filter_var($this->option('after'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($size === false || $after === false) {
            $this->error('Use chunk 1..500 and a non-negative resume ID.');

            return self::INVALID;
        }
        $count = 0;
        $dry = (bool) $this->option('dry-run');
        $states = ['pending', 'queued'];
        if ($this->option('retry-failed')) {
            $states[] = 'failed';
        }
        DB::table('media_assets')->select('id')->whereIn('webp_status', $states)->where('id', '>', $after)
            ->chunkById($size, function ($rows) use ($dry, &$count): void {
                foreach ($rows as $row) {
                    if (! $dry) {
                        ConvertMediaToWebpJob::dispatch((int) $row->id);
                    }
                    $count++;
                }
                $this->line('cursor='.$rows->last()->id.' matched='.$count);
            });
        $this->info(($dry ? 'DRY-RUN' : 'QUEUED').': '.$count);

        return self::SUCCESS;
    }
}
