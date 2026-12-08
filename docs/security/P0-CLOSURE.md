# P0 engineering closure — essential security foundation

Decision: the maintainer explicitly requested a narrower P0 and removal of unnecessary infrastructure. The accepted product boundary is a reusable, trusted-host foundation for scanner integrations, not a sandbox, key-management system, artifact distribution service or security certification. This supersedes the earlier expanded P0 closure plan. Acceptance of the revised scope requires green CI and Code Quality on the closing PR revision; no prior green run substitutes for this.

## Retained scope and exit evidence

| Work package | Essential P0 deliverable |
|---|---|
| P0.1–2 | Threat model, architecture, contracts, and documented boundaries |
| P0.3–4 | Early explicit untrusted-mode refusal before project autoload/configuration; diagnostic-only doctor; legacy trusted mode preserved |
| P0.5–6 | Trusted Linux direct-child execution, explicit environment, timeout, combined output budget, cooperative cancellation; non-complete results discard output |
| P0.7–8 | Independently supplied executable pin and protected installation prerequisite; no automatic download, substitute or provisioning in the new provider path |
| P0.9 | Strict declarative configuration and policy with independent digest anchors; no untrusted override |
| P0.10–11 | Normalized findings, conservative deduplication, required-provider fail-closed policy and reasons |
| P0.12 | Canonical evidence bound to caller-supplied context, integrity verification and decision recomputation; no authenticity or independent source measurement claim |
| P0.13 | Existing pinned CI/release actions, minimum permissions, audits and artifact digest gates |
| P0.14 | Written responsible disclosure guidance; operational channel/staffing verification is a maintainer task |
| P0.15 | Synthetic integration preflights plus full CI, PHPStan, Psalm, style, PHPUnit and PHAR gates on the closing revision |

## Removed from the unmerged follow-up

The expanded PR #33 experiments are intentionally excluded from the maintained tree: custom Git object reconstruction, source tree hashing, local tool publication, owner and publisher signature protocols, custom signing and replay marker APIs, cgroup backend, executor interface introduced only for that backend, and their tests and specifications (SPEC-015 through SPEC-019). The prior commits remain available in the PR history; they are not shipped or required. No functionality already merged through PR #32 is removed. Keep the minimal direct-child cancellation improvement and four regression checks. No Sodium, cgroup, Docker or Git subprocess dependency is added by this change.

## Verification

The merged PR #32 head 41cdfc114886eea6ee8783dddc8e396935eb8fa1 passed [CI](https://github.com/KaririCode-PHP/devkit/actions/runs/48043812773) and [Code Quality](https://github.com/KaririCode-PHP/devkit/actions/runs/48043812821), including PHPUnit and PHAR. The removed experimental head 81c6d1f also passed its own CI; that is historical, not evidence of the reduced revision.

On PHP 8.4.24, local reduced-tree lint and both preflights passed: 24 foundation + 32 orchestration checks = 56. The new checks cover cancellation before spawn, cancellation during a running child, discarded output and required-provider failure. These are local integration checks, not the full PHPUnit suite. The existing CI runs the same two scripts before dependency installation; no additional workflow or lowered gate. Closing revision ab395158c8f40bda591ea6dcb12293bdfbf045e9 passed [CI](https://github.com/KaririCode-PHP/devkit/actions/runs/48050133696) and [Code Quality](https://github.com/KaririCode-PHP/devkit/actions/runs/48050133694). PR #33 was squash-merged into main at 4e01e9a1b00b8dc6a2b3db2ee89716b3fa408fe9; the merged tree matched the tested tree. Essential P0 is accepted. No release is implied.

## Next work and explicit exclusions

P1 begins with Composer Audit integration, then toolchain lock, OSV, Psalm taint, Semgrep and Gitleaks, using existing mature tools and their documented output protocols. Deliver usable adapters, actionable findings and reporting before expanding infrastructure. P1 owns scanner-specific parsing, safe disclosure, schema parity, exceptions, real-provider regression and CLI integration. P2 owns supply-chain verification using upstream-standard mechanisms (e.g. Sigstore/SLSA when applicable); never invent a key lifecycle, signature format or installer without demonstrated need. Host isolation belongs to externally managed CI/containers/OS and advanced authorized testing (P3); not a requirement for P0. Operational repository protection and private disclosure channel availability remain maintainer responsibilities. Untrusted project execution, hostile-process containment, CPU/memory quotas, authenticated publisher identity, independent source measurement, and race-resistant admission are unsupported in this P0. Do not present them as implemented or turn absence of findings into a security certification.

The revised P0 is a foundation acceptance, not an assertion that all future security features have been delivered.

The subsequent [scope-controlled roadmap](SECURITY-ROADMAP.md) defines the fixed P1–P5 checklists and supersedes the earlier broad lists.
