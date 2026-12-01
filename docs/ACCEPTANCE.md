# Acceptance record — 2026-11-28

| Gate | Baseline result | Evidence |
|---|---|---|
| Hosted CI | PASS | [run 46156386168](https://github.com/MohebHuani/media-pipeline-async-worker/actions/runs/46156386168) |
| SQLite / MySQL | PASS each | 13 tests / 67 assertions |
| SQLite app statement coverage | 113/125 (90.40%) | Clover artifact |
| Redis integration | PASS | Nine synthetic images processed by three Redis queue workers (3 jobs each); duplicate processing left the variant manifest unchanged. Earlier SQLite worker batch: 48 assets, 108 variants, 86.37% aggregate reduction, with a transient SQLite lock recovered. |
| Docker build, health, migrations, loopback /up, non-root runtime | PASS | CI logs |
| Locked Composer advisory audit | PASS at run date | CI logs |
| Container HIGH/CRITICAL scan | NOT RUN on baseline | Historical baseline; see V8 result below |
| New resilience acceptance | NOT RUN on baseline | The closure branch adds terminal missing-original failure, failed-job persistence, and operator redrive with restored source. Hard-kill orphan cleanup and cloud storage remain unverified. |
| Independent penetration assessment / real production / CD | NOT RUN | Out of verified scope |

Baseline commit: `10561b57b3aa535390a605d16c59c8034ee997cb`. Branch changes are not covered by the baseline run. A subsequent green V8 run is documented below; release review remains separate. Preserve old artifacts. The owner-approved MIT license is present; publication remains conditional on rights verification. Private source only.

## V8 acceptance — 28 November 2026

- [Successful manual CI run 46194445952](https://github.com/MohebHuani/media-pipeline-async-worker/actions/runs/46194445952) on exact closure commit `98bdd8c0705425828b7861f91c542dc966a223a2`.
- SQLite: 13 tests / 67 assertions. MySQL: 13 tests / 67 assertions; total 26 tests / 134 assertions.
- Job and recorded steps succeeded: lockfile/source hygiene, SQLite, real MySQL and Redis, isolated image build and upload. Strict Trivy HIGH/CRITICAL exit gate passed for five service images at the run date. Logs contain five OS detection entries. Scanner JSON and JUnit artifacts are currently unavailable through the artifact API; raw logs and job metadata were retained privately on 1 December.
- Main contains the V8 code and subsequent MIT LICENSE addition; these results apply to the tested closure commit, not a new execution on this documentation candidate.
- No production, independent penetration assessment, fresh vulnerability guarantee or general backup/restore claim. Release remains subject to owner approval and publication checks.
