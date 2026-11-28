# Acceptance record — 2026-11-28

| Gate | Baseline result | Evidence |
|---|---|---|
| Hosted CI | PASS | [run 46156386168](https://github.com/MohebHuani/media-pipeline-async-worker/actions/runs/46156386168) |
| SQLite / MySQL | PASS each | 13 tests / 67 assertions |
| SQLite app statement coverage | 113/125 (90.40%) | Clover artifact |
| Redis integration | PASS | Nine synthetic images processed by three Redis queue workers (3 jobs each); duplicate processing left the variant manifest unchanged. Earlier SQLite worker batch: 48 assets, 108 variants, 86.37% aggregate reduction, with a transient SQLite lock recovered. |
| Docker build, health, migrations, loopback /up, non-root runtime | PASS | CI logs |
| Locked Composer advisory audit | PASS at run date | CI logs |
| Container HIGH/CRITICAL scan | NOT RUN on baseline | Closure branch gate pending |
| New resilience acceptance | NOT RUN on baseline | The closure branch adds terminal missing-original failure, failed-job persistence, and operator redrive with restored source. Hard-kill orphan cleanup and cloud storage remain unverified. |
| Independent penetration assessment / real production / CD | NOT RUN | Out of verified scope |

Baseline commit: `10561b57b3aa535390a605d16c59c8034ee997cb`. Branch changes are not covered by the baseline run. Require a new green run on the exact closure commit before promoting. Preserve old artifacts. MIT remains conditional on verified ownership; see license proposal. Private source only.
