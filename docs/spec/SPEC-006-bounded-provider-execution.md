# SPEC-006: Bounded provider execution

Version: draft 0.2. Trusted Linux direct-child foundation, not wired to existing CLI commands.

| ID | Contract | Acceptance |
|---|---|---|
| EX-01 | Absolute executable and working directory; no shell interpolation; valid budgets | Missing executable, invalid budget and path fixtures |
| EX-02 | Explicit child environment, no implicit inheritance | Parent canary absent; supplied value present |
| EX-03 | Monotonic deadline (1–300000 ms); monitor even if output streams close | Sleeping and closed-stream fixtures |
| EX-04 | Combined stdout/stderr budget (1–16777216 bytes) | Individual and combined overflow; exact boundary accepted |
| EX-05 | Concurrent nonblocking stream capture | Both streams populated correctly |
| EX-06 | Completed preserves exit code; failures have null exit code and empty streams | Nonzero completion, timeout, output limit and missing binary |
| EX-07 | Terminate direct child still reported running and close pipes on failure; cooperative cancellation | Direct-child timeout and cancellation fixtures |
| EX-08 | No policy pass inferred from process status | Provider policy integration pending |

Outcome values: completed, spawn_error, timeout, output_limit, io_error, cancelled. An invalid invocation raises InvalidArgumentException; other PHP/runtime exceptions must be treated as operational failures by the future orchestrator. The result is operational, not a normalized finding or security verdict.

Scope: trusted launcher/runtime and independently trusted provider only; Linux host. Not safe for arbitrary executable input. No inherited environment does not imply isolation from filesystem, network, process or OS resources. No total memory/CPU or hard deadline guarantee. An optional trusted nonblocking cancellation closure is polled before spawn and during collection; cancellation returns no partial output. No descendant-tree containment, Docker support or integration with legacy commands.

Validation: targeted subprocess tests, PHPUnit integration, static analysis, style, PHAR regression and provider admission tests. Record revision and exact artifacts. P0 accepts this deliberately bounded trusted-host contract; descendant containment and OS quotas must be supplied by external infrastructure when required. See [P0 closure](../security/P0-CLOSURE.md).
