# Security and acceptance scope

Personal reference implementation; report findings privately to the owner. Use unique secrets, TLS, least-privileged DB access, restricted Redis access, private storage, debug disabled, and explicit rotation. Do not expose private payloads or exception logs. The successful [hosted run](https://github.com/MohebHuani/media-pipeline-async-worker/actions/runs/46156386168) verifies functional contracts, Composer audit, source hygiene, and isolated service/container behavior for commit `10561b57b3aa535390a605d16c59c8034ee997cb`, not a comprehensive independent penetration test.

Nine synthetic images processed by three Redis queue workers (3 jobs each); duplicate processing left the variant manifest unchanged. Earlier SQLite worker batch: 48 assets, 108 variants, 86.37% aggregate reduction, with a transient SQLite lock recovered.

The closure branch adds terminal missing-original failure, failed-job persistence, and operator redrive with restored source. Hard-kill orphan cleanup and cloud storage remain unverified.

The strict container scan gate passed on the V8 closure commit at the run date. Failed-job payloads and exception details are sensitive operational records; restrict access and define retention. No claim of OWASP certification, no production data, no public release. See [threat model](THREAT-MODEL.md), [acceptance](ACCEPTANCE.md) and [operations](OPERATIONS-RUNBOOK.md).

V8 evidence: [run 46194445952](https://github.com/MohebHuani/media-pipeline-async-worker/actions/runs/46194445952), 28 November 2026. Strict Trivy exit gate passed; raw logs and successful job metadata were preserved. The individual scanner JSON is currently unavailable; results are historical, not a guarantee of current dependency security. See [V8 acceptance](ACCEPTANCE.md).
