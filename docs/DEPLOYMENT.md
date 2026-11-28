# Container deployment — isolated reference topology

Verified on hosted Linux at commit `10561b57b3aa535390a605d16c59c8034ee997cb` in [CI](https://github.com/MohebHuani/media-pipeline-async-worker/actions/runs/46156386168). The application uses PHP-FPM, a queue worker, MySQL and Redis, with Nginx HTTP bound to loopback (default 127.0.0.1:8080). The application runs non-root. Database and cache are not published to the host. Container health checks and /up passed; these are smoke checks, not production availability or backup certification.

Use a disposable isolated environment; supply a unique APP_KEY, DB_PASSWORD, DB_ROOT_PASSWORD, MEDIA_INGEST_TOKEN from a private environment file or secret manager. Do not commit it. Use HTTPS ingress and restrict access before any external exposure. Validate Compose, start MySQL and Redis, wait for authenticated TCP readiness, migrate before starting the workers, then start the remaining services. Media uses a shared private local volume; verify ownership and storage quotas. S3/MinIO is not tested. 

The closure branch uses pinned image digests and adds a strict Trivy HIGH/CRITICAL vulnerability gate for the built app and MySQL/Redis/Nginx images; new gate results are pending. No external deployment or hosted CD is configured. Review [security and residual risks](SECURITY.md) and [operations](OPERATIONS-RUNBOOK.md) before use.
