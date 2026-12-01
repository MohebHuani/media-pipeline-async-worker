# media-pipeline-async-worker

Personal engineering reference project using Laravel 12 and PHP 8.3. Authenticated image ingestion, bounded decoding, EXIF orientation, private originals and WebP variants.

## Local development (isolated SQLite)

Install PHP 8.3 with PDO SQLite, mbstring, XML and Composer; media additionally requires GD with WebP and EXIF.

1. Run composer install --no-interaction --prefer-dist.
2. Copy .env.example to .env and run php artisan key:generate.
3. Create an empty database/database.sqlite file and set DB_DATABASE to its absolute path.
4. Run php artisan migrate against that new local database only.
5. Run php artisan serve for local development.

## Quality gates

Run vendor/bin/pest --fail-on-warning, vendor/bin/pint --test, and vendor/bin/phpstan analyse app --level=6. Local tests use SQLite and synchronous queues by default. See the release matrix for the results on each backend; local defaults do not exercise Redis or container networking.

## Operations

Use media:optimize-batch --dry-run before dispatch; --after resumes a cursor and --retry-failed includes failed assets.

See docs/openapi.yaml for the API contract and docs/OPERATIONS-RUNBOOK.md for recovery. Do not expose the development server publicly. No production deployment is claimed.
## Engineering scope

An upload endpoint needs to bound the work it accepts without tying a client request to the cost of encoding multiple responsive variants. The original must remain available when conversion fails.

Store first, publish last. SQL and object storage do not share a transaction. If a write throws, the job cleans its attempt and leaves the original available. The batch cursor redrives unfinished records; duplicate handling does not imply exactly-once job delivery. Hard process loss can still require orphan inspection.

Four synthetic assets totaling 247,891 bytes yielded 34,092 bytes of variants in 3.97 seconds including worker startup. The local PHP allocator peaked at 44 MiB per worker. Some individual inputs grew; the 86.25% aggregate saving is not a universal compression ratio.

**Reproduce:** `php tools/worker-acceptance.php` creates synthetic fixtures and runs separate workers against isolated SQLite, file locks and local private storage. Compare input/output bytes and inspect the retry checks, not just elapsed time.

Read [architecture](ARCHITECTURE.md), [decision record](docs/adr/0001-consistency-boundary.md), [OpenAPI](docs/openapi.yaml), [Postman requests](docs/postman.collection.json), [test instructions](docs/TESTING.md) and the [MIT license](LICENSE). Supply tokens in a private local Postman environment.

## Verified engineering evidence — 28 November 2026

The private hosted [CI run](https://github.com/MohebHuani/media-pipeline-async-worker/actions/runs/46156386168) succeeded for commit `10561b57b3aa535390a605d16c59c8034ee997cb` on Ubuntu 24.04 with PHP 8.3 / Laravel 12.74.0. SQLite and MySQL each passed 13 tests / 67 assertions; SQLite application statement coverage 113/125 (90.40%). Composer locked audit reported no known advisories at the time. Docker Compose build, migrations, loopback /up, service health and non-root application execution succeeded.

Nine synthetic images processed by three Redis queue workers (3 jobs each); duplicate processing left the variant manifest unchanged. Earlier SQLite worker batch: 48 assets, 108 variants, 86.37% aggregate reduction, with a transient SQLite lock recovered.

The closure branch adds terminal missing-original failure, failed-job persistence, and operator redrive with restored source. Hard-kill orphan cleanup and cloud storage remain unverified. See [acceptance scope](docs/ACCEPTANCE.md), [security](docs/SECURITY.md) and [deployment](docs/DEPLOYMENT.md). No production deployment, CD pipeline, independent penetration test or universal security guarantee is claimed.

## V8 verified acceptance

[Manual CI run 46194445952](https://github.com/MohebHuani/media-pipeline-async-worker/actions/runs/46194445952) completed successfully on 28 November 2026 at the exact V8 commit. Each of SQLite and MySQL passed 13 tests / 67 assertions. The real Redis, isolated image build and strict Trivy HIGH/CRITICAL gates passed at the run date. See [acceptance record](docs/ACCEPTANCE.md) for evidence limitations and scope. This is a personal engineering reference, not a deployed production service.
