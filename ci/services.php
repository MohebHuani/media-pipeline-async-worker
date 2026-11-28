<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || DB::getDriverName() !== 'mysql' || DB::getDatabaseName() !== 'portfolio_ci' || config('cache.default') !== 'redis') {
    throw new RuntimeException('Expected the isolated CI database and Redis store.');
}

DB::selectOne('SELECT 1');
$key = 'ci:'.bin2hex(random_bytes(12));
$cache = Cache::store('redis');
try {
    if (! $cache->add($key, 1, 30) || $cache->add($key, 1, 30) || (int) $cache->increment($key) !== 2) {
        throw new RuntimeException('Redis integration failed.');
    }
} finally {
    $cache->forget($key);
}
echo "MySQL SELECT and Redis add/increment passed.\n";
