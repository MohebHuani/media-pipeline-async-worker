# Unreleased â€” engineering review candidate

- The authenticated endpoint inspects and decodes the image before persisting its generated private path. It records a pending asset, then dispatches conversion. The worker derives distinct target widths, preserves transparency and aspect ratio, and writes under a per-attempt prefix before publishing a manifest.
- Added a reproducible local acceptance path: `php tools/worker-acceptance.php` creates synthetic fixtures and runs separate workers against isolated SQLite, file locks and local private storage. Compare input/output bytes and inspect the retry checks, not just elapsed time.
- Public deployment and hosted CI are not represented by this changelog.