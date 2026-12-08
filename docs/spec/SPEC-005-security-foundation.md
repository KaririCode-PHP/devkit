# SPEC-005: Security foundation

Version: draft 0.16. F-01 through F-04 are addressed by the initial code slice; F-05 has an explicit CLI refusal candidate, not a general sandbox. Acceptance requires executed tests.

| ID | Requirement | Acceptance |
|---|---|---|
| F-01 | Legacy audit must preserve exit code and avoid claiming findings on arbitrary nonzero status. | Error-path test; inspect output and original code |
| F-02 | Secret scanner must fail nonzero on regex evaluation failure. | Controlled regex error fixture / review |
| F-03 | Diagnostic paths must not inject terminal controls or forged lines; matched secret values must not be emitted. | Newline path and secret redaction regression |
| F-04 | Findings are sorted for reproducible diagnostics. | Reverse insertion order regression |
| F-05 | Trust decision precedes executable configuration and provisioning. | Sentinel checkout tests; no scripts run |
| F-06 | Required provider failure, timeout, missing binary or malformed output cannot pass. | Fake provider matrix |
| F-07 | Bound process time, output and environment. | Timeout, output flood, environment canary |
| F-08 | Verify tool origins and pin strict-mode artifacts. | Tampered binary / path shadow tests |
| F-09 | Declarative policy rejects unknown keys and weakening overrides. | Schema and precedence tests |
| F-10 | Versioned finding/evidence contracts separate execution from policy. | Roundtrip and failure-state fixtures |
| F-11 | Preserve legacy host/Docker behavior for trusted projects. | Integration and PHAR regression |
| F-12 | Evidence is revision-bound, redacted and tamper-evident. | Changed revision, secret, digest mismatch tests |

Initial scope: existing scanner remains heuristic, size-limited, working-tree-only; skipped binary, large, symlink and excluded files are not certified. Existing audit remains governed by Composer policy. The opt-in startup refusal gate is implemented as a candidate; safe declarative inspection, providers, SARIF and CLI policy integration remain unimplemented. No security certification or untrusted-execution guarantee.

Validation: PHP 8.4+, syntax lint, PHPUnit targeted integration and full suite, PHPStan/Psalm, style checks, PHAR build and self-test. Record tool versions, command output and revision; if unavailable, state that evidence is pending.

## F-05 startup admission contract

Before Composer autoload, the independently trusted launcher MUST read only argv and KCODE_UNTRUSTED for this decision. Flag before the literal -- or environment value 1 selects refusal mode. Invalid environment values fail with 2. The exact security:doctor invocation (after stripping the flag) is informational and performs no project checks. In refusal mode any other invocation MUST return 2 without project discovery, executable configuration, provisioning, runner execution or Docker. Neither mode authenticates the launcher itself. The default remains legacy trusted execution. Tests must include a malicious-configuration sentinel, no Composer/Docker calls, no .kcode creation, source/PHAR parity and a trusted-mode regression. Full F-05 acceptance also requires review of future allowlisted operations.

## F-07 bounded execution candidate

The separate Linux host executor implements explicit child environment, a monotonic deadline, combined capture budget and operational outcomes for independently trusted providers. It is not integrated with existing commands. External cancellation, process-tree containment, OS memory/CPU limits and provider admission remain open. See [SPEC-006](SPEC-006-bounded-provider-execution.md).

## F-08 pinned provider admission candidate

An explicit digest verification gate precedes bounded execution in the new provider facade. It supports independently protected Linux installations only. Publisher authentication, race-resistant admission and provisioning remain open. See [SPEC-007](SPEC-007-provider-admission.md).

## F-09 declarative configuration candidate

Strict JSON parser and interchange schema are introduced for caller-trusted provider declarations. No checkout discovery or merging. Authenticated owner-policy loading and precedence remain open. See [SPEC-008](SPEC-008-security-configuration.md).

## F-10 normalized finding candidate

SecurityFinding and FindingSet implement immutable metadata, deterministic identity and conservative record normalization. Provider adapters, run context, evidence contracts, semantic classification and policy evaluation remain open. See [SPEC-009](SPEC-009-security-finding.md).

## F-06 policy evaluation candidate

A pure policy evaluator now blocks missing required reports, non-complete status, unknown severity and mismatched scope or declared pin. Trusted adapter mapping and evidence-bound scope, exceptions and CLI integration remain open. See [SPEC-010](SPEC-010-security-policy-engine.md).

## F-12 evidence integrity candidate

SecurityEvidence generates a scope from caller-supplied revision/source/run context and normalized configuration and policy digests. Verification requires independently expected digest and context, reconstructs validated reports and recomputes the decision. Trusted measurement, authentication, replay prevention, richer provenance and CLI remain open. See [SPEC-011](SPEC-011-security-evidence.md).

## P0.13 CI security candidate

Pin action references, limit workflow permissions, bound jobs, audit resolved locks and strengthen release handoff. Actual CI and repository policy verification remain outstanding. See [SPEC-012](SPEC-012-ci-security-hardening.md).

## P0.14/P0.15 disclosure and regression candidates

Publish a security policy and coordinated response process; private channel availability and maintainer staffing are unconfirmed. Add a dependency-free synthetic provider integration preflight. Full P0 closure remains subject to [SPEC-013](SPEC-013-security-regression-and-disclosure.md) and the [remaining acceptance gates](../security/SECURITY-REGRESSION.md).

## P0 integration candidate

See [SPEC-014](SPEC-014-security-orchestration.md) and [P0 closure](../security/P0-CLOSURE.md). Owner digest admission and a trusted host adapter orchestrator connect existing primitives. Closure remains conditional on the listed gates.

## Protected foundation follow-up

See [SPEC-015](SPEC-015-protected-foundation-controls.md): measured protected source, offline pinned installation, detached signed evidence and local replay marker. Trust prerequisites and remaining acceptance remain explicit.

## Owner-authorized measured execution

[SPEC-016](SPEC-016-owner-authorized-security-run.md) binds approved source, policy, configuration and executor key to an independently trusted owner signature. A measured execution and evidence acceptance API composes verification, recomputation and single consumption. Operational trust roots and remaining P0 acceptance controls are not implied.

## Optional Linux resource containment candidate

[SPEC-017](SPEC-017-cgroup-resource-containment.md) defines explicit cgroup v2 selection, quota setup/read-back, process-tree cleanup and cooperative cancellation. Positive kernel acceptance and authenticated backend selection remain open; unavailable isolation never silently falls back.

## Git snapshot verification candidate

[SPEC-018](SPEC-018-git-snapshot-verification.md) reconstructs the Git tree of a protected export and verifies raw commit identity before and after an authorized run, with independent acceptance. It does not attest upstream commit signatures, acquisition or immutable storage.

## Publisher-authenticated provisioning candidate

[SPEC-019](SPEC-019-publisher-authentication.md) defines explicit publisher-signed artifact identity verification before digest-pinned offline publication. Independently trusted publisher keys are caller supplied; mandatory admission, key lifecycle and upstream attestations remain open.
