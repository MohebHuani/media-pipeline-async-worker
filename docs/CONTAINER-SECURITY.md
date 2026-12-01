# Container dependency remediation

V7 hosted contracts and recovery checks passed; the strict Trivy HIGH/CRITICAL image gate failed on shared third-party components. V8 changes runtime dependencies, not application contracts or scan thresholds.

- PHP: update stable Alpine packages, require libxml2 >= 2.13.9-r5.
- Redis: preserve upstream entrypoint, require libcrypto3/libssl3 >= 3.5.9-r2.
- HTTP: minimal Alpine Nginx >= 1.30.7-r0, non-root nginx user, port 8080 and writable temporary paths; optional modules omitted.
- MySQL: retain pinned upstream 8.4 server and mysql CLI, remove optional mysql-shell RPM through the package manager. Rebuild the upstream gosu 1.19 source at commit 6456aaa0f3c854d199d0f037f068eb97515b7513 with digest-pinned Go 1.27.4; tar SHA256 33d7537d588ea49458b9509bcf4554bdf5ceacc66da71e5caa1058ea3b689c3b. Preserve entrypoint, privilege drop and license.

Base images are pinned. APK security updates use signed stable repositories at build time; derived bytes are not assumed reproducible across dates. CI tests remediated Compose MySQL/Redis services using loopback-only ports and disposable volumes; scans all five service images, including worker. No vulnerability exclusions or threshold relaxation.

Hosted rebuild, service contracts and clean HIGH/CRITICAL results are required before acceptance. No production deployment or independent security certification is claimed.

## Recorded V8 outcome

[Run 46194445952](https://github.com/MohebHuani/media-pipeline-async-worker/actions/runs/46194445952) passed on 28 November 2026, including the strict five-image HIGH/CRITICAL gate. The original run logs were retained; the scanner JSON artifact is currently unavailable. Rebuilt images can differ over time; reassess at release or deployment.
