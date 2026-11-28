# Private image ingest and asynchronous WebP pipeline

An upload endpoint needs to bound the work it accepts without tying a client request to the cost of encoding multiple responsive variants. The original must remain available when conversion fails.

The authenticated endpoint inspects and decodes the image before persisting its generated private path. It records a pending asset, then dispatches conversion. The worker derives distinct target widths, preserves transparency and aspect ratio, and writes under a per-attempt prefix before publishing a manifest.

```mermaid
flowchart TD
n00["Uploader"] --> n01["Verified image"] --> n02["Private original"] --> n03["Pending row"]
n10["Pending row"] --> n11["Queue worker"] --> n12["Staged WebP"] --> n13["Published manifest"]
```

## Consistency boundary

Store first, publish last. SQL and object storage do not share a transaction. If a write throws, the job cleans its attempt and leaves the original available. The batch cursor redrives unfinished records; duplicate handling does not imply exactly-once job delivery. Hard process loss can still require orphan inspection.

## Evidence and scope

Four synthetic assets totaling 247,891 bytes yielded 34,092 bytes of variants in 3.97 seconds including worker startup. The local PHP allocator peaked at 44 MiB per worker. Some individual inputs grew; the 86.25% aggregate saving is not a universal compression ratio.

`php tools/worker-acceptance.php` creates synthetic fixtures and runs separate workers against isolated SQLite, file locks and local private storage. Compare input/output bytes and inspect the retry checks, not just elapsed time.
