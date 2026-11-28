# Decision 0001: publish manifests after successful writes

Status: implemented in this personal reference application.

**Context.** An upload endpoint needs to bound the work it accepts without tying a client request to the cost of encoding multiple responsive variants. The original must remain available when conversion fails.

**Decision.** Store first, publish last. SQL and object storage do not share a transaction. If a write throws, the job cleans its attempt and leaves the original available. The batch cursor redrives unfinished records; duplicate handling does not imply exactly-once job delivery. Hard process loss can still require orphan inspection.

**Alternative considered in this analysis.** Writing to stable public keys before commit makes partial output visible and makes overlapping conversions unsafe.

**Verification.** `php tools/worker-acceptance.php` creates synthetic fixtures and runs separate workers against isolated SQLite, file locks and local private storage. Compare input/output bytes and inspect the retry checks, not just elapsed time.