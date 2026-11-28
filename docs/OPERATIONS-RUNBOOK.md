# Operations runbook

Use media:optimize-batch --dry-run before dispatch; --after resumes a cursor and --retry-failed includes failed assets.

Use only an isolated database and storage namespace. Inspect logs without recording credentials or raw sensitive payloads. Stop intake before recovery, back up database and storage, restore to a separate environment, and verify integrity before resuming. Redis worker recovery and restore drills are not yet verified.
