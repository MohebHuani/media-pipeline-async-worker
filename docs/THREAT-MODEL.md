# Media worker: threat model

**Assets:** private original bytes (possibly including camera metadata), generated variants, manifest rows, ingestion credential, worker memory and disk space.

**Boundaries:** an authenticated API hands bytes to GD/EXIF, a private disk and a database; queued work carries only an internal asset ID. Original filenames are not storage keys. No public variant-serving route or URL fetcher is required.

| Threat | Design control | Review evidence |
|---|---|---|
| Mislabelled, oversized or malformed image | Header magic, fileinfo and decoded image dimensions must agree; 8 MiB, 8192-pixel edge and 8M-pixel limits precede full decode. | IngestionTest, MagicByteValidatorTest |
| Unauthorised writes / unsafe filenames | Configured bearer credential is checked before validation; internal UUIDs name originals and output generations; private object writes. | IngestionTest |
| Leaking EXIF or damaging transparency | Rotate JPEG before re-encoding; produce fresh WebP pixel data; preserve alpha. Original stays private and retains metadata. | IngestionTest, ConversionTest |
| Readers seeing incomplete output | Write generation-specific variants, then publish the manifest in one conditional DB update. Caught errors remove staging; completed records survive stale job failures. | StorageFailureTest, FailureRecoveryTest |
| Duplicate or abandoned work | Per-asset overlap lock plus conditional publication. Bounded retries/backoff and batch cursor enable recovery. | worker-acceptance.php; distinguish local file locks from distributed locks |

**Residual risk:** hard termination or disk deletion failure can leave unreferenced files; inventory and reconcile offline before deleting, never delete originals solely by age. The shared upload key is a service credential, not per-user access control. Throttling and decoder limits do not establish a lifetime storage quota or immunity to decoder vulnerabilities. Keep PHP/GD patched; place the disk outside the document root.