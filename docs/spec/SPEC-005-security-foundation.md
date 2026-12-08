# SPEC-005: Security foundation

Version: 1.0 scope revision. Maintainer-approved essential P0; see [closure decision](../security/P0-CLOSURE.md) for rationale, exclusions and exact acceptance gates.

| ID | Requirement | Acceptance |
|---|---|---|
| F-01 | Legacy audit preserves exit codes and does not mislabel arbitrary failures as findings | Error-path regression |
| F-02 | Secret scanner fails nonzero on regex errors | Controlled error fixture / review |
| F-03 | Diagnostic paths do not inject terminal controls or forged lines; matched secret values not emitted | Path and secret redaction regression |
| F-04 | Findings are sorted for reproducible diagnostics | Ordering regression |
| F-05 | Explicit untrusted-mode refusal precedes executable project configuration and provisioning | Startup sentinel and PHAR tests |
| F-06 | Required provider failure, timeout, cancellation, missing binary or malformed output cannot pass | Synthetic provider matrix |
| F-07 | Bound direct-child capture time and combined output; explicit environment and cancellation | Timeout, flood, environment, cancellation fixtures |
| F-08 | Verify independently supplied tool digest before execution on protected host; no implicit substitute or installation | Tampered binary / path rejection |
| F-09 | Strict caller-supplied configuration and policy; unknown keys rejected, no untrusted override | Parsing and digest mismatch fixtures |
| F-10 | Versioned finding, report and policy contracts distinguish execution status and decision | Roundtrip and failure fixtures |
| F-11 | Preserve legacy trusted behavior and PHAR distribution | Existing full CI and smoke gates |
| F-12 | Evidence binds caller-supplied revision, source, run and policy context; independently expected digest; no raw provider output; recompute verdict | Changed context, forged decision and digest mismatch fixtures |

P0 is a reusable foundation for trusted Linux provider execution. The opt-in pre-autoload refusal mode reads argv and KCODE_UNTRUSTED; invalid values or disallowed commands fail with code 2. The exact security:doctor invocation is informational and executes no project checks. No automatic trust inference, sandbox, untrusted scanning, or legacy command migration is claimed.

Contracts: [SPEC-006](SPEC-006-bounded-provider-execution.md), [SPEC-007](SPEC-007-provider-admission.md), [SPEC-008](SPEC-008-security-configuration.md), [SPEC-009](SPEC-009-security-finding.md), [SPEC-010](SPEC-010-security-policy-engine.md), [SPEC-011](SPEC-011-security-evidence.md), [SPEC-012](SPEC-012-ci-security-hardening.md), [SPEC-013](SPEC-013-security-regression-and-disclosure.md), [SPEC-014](SPEC-014-security-orchestration.md). Provider adapters are trusted code; caller authenticates configuration/digest and run context independently. Structural schemas are not a proof of runtime equivalence. Metadata requires adapter sanitization; no universal redaction guarantee. Real scanner integration, CLI, and richer evidence/reporting are P1. Standard upstream provenance verification is P2. External isolation for authorized active testing is P3. See closure decision for remaining operational obligations and exclusions.

Acceptance: both dependency-free integration preflights plus the existing full CI and Code Quality workflows (PHPUnit, PHPStan, Psalm, style, PHAR). Record the exact closing revision. No security certification or release is implied.
