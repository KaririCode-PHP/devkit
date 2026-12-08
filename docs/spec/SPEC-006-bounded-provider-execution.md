# SPEC-006: Bounded provider execution

Version: draft 0.1. Initial Linux host candidate, not wired to existing CLI commands.

| ID | Contract | Acceptance |
|---|---|---|
| EX-01 | Absolute executable and working directory; no shell interpolation; valid budgets | Missing executable, invalid budget and path fixtures |
| EX-02 | Explicit child environment, no implicit inheritance | Parent canary absent; supplied value present |
| EX-03 | Monotonic deadline (1–300000 ms); monitor even if output streams close | Sleeping and closed-stream fixtures |
| EX-04 | Combined stdout/stderr budget (1–16777216 bytes) | Individual and combined overflow; exact boundary accepted |
| EX-05 | Concurrent nonblocking stream capture | Both streams populated correctly |
| EX-06 | Completed preserves exit code; failures have null exit code and empty streams | Nonzero completion, timeout, output limit and missing binary |
| EX-07 | Terminate direct child and close pipes on failure | Direct-child timeout; process-tree controls remain open |
| EX-08 | No policy pass inferred from process status | Provider policy integration pending |

Outcome values: completed, spawn_error, timeout, output_limit, io_error. An invalid invocation raises InvalidArgumentException; other PHP/runtime exceptions must be treated as operational failures by the future orchestrator. The result is operational, not a normalized finding or security verdict.

Scope: trusted launcher/runtime and independently trusted provider only; Linux host. Not safe for arbitrary executable input. No inherited environment does not imply isolation from filesystem, network, process or OS resources. No total memory/CPU or hard deadline guarantee. No external cancellation, descendant-tree containment, Docker support or integration with legacy commands.

Validation: targeted subprocess tests, PHPUnit integration, static analysis, style, PHAR regression and provider admission tests. Record revision and exact artifacts. Full P0.5/P0.6 closure requires the outstanding controls and integration, not just this primitive.

Follow-up: direct-child cancellation and an explicit optional cgroup v2 backend are described in [SPEC-017](SPEC-017-cgroup-resource-containment.md). New outcomes: cancelled, isolation_unavailable, containment_error. The original direct-child scope remains restricted. Positive kernel containment and quotas are not yet accepted.
