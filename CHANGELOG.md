# Unreleased — v1.0.0 review candidate

- The authenticated endpoint inspects and decodes the image before persisting its generated private path. It records a pending asset, then dispatches conversion. The worker derives distinct target widths, preserves transparency and aspect ratio, and writes under a per-attempt prefix before publishing a manifest.
- Added a reproducible local acceptance path: `php tools/worker-acceptance.php` creates synthetic fixtures and runs separate workers against isolated SQLite, file locks and local private storage. Compare input/output bytes and inspect the retry checks, not just elapsed time.
- No public or production deployment is claimed.
## V8 review scope
- Added resilience acceptance gates and remediated container dependencies without relaxing HIGH/CRITICAL thresholds.
- Recorded the successful V8 hosted run 46194445952 (26 tests / 134 assertions across SQLite and MySQL).
- MIT license added after V8 merge. No v1.0.0 tag or publication yet.
