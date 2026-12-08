# SPEC-005: Security foundation

Version: draft 0.1. Normative target requirements; only F-01 through F-04 are addressed by the initial code slice. Acceptance requires executed tests.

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

Initial scope: existing scanner remains heuristic, size-limited, working-tree-only; skipped binary, large, symlink and excluded files are not certified. Existing audit remains governed by Composer policy. New trust context, providers, SARIF and policy engine are explicitly not implemented. No security certification or untrusted-execution guarantee.

Validation: PHP 8.4+, syntax lint, PHPUnit targeted integration and full suite, PHPStan/Psalm, style checks, PHAR build and self-test. Record tool versions, command output and revision; if unavailable, state that evidence is pending.
