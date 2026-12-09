# SPEC-005: Security foundation

**Version:** 1.0
**Status:** Normative (unreleased)
**Date:** 2026-12-08

## 1. Purpose

This specification states the requirements of the security foundation of KaririCode Devkit and names the specifications that detail them. The foundation is a reusable base for running security tools the owner trusts on a trusted Linux host, and for deciding from their normalized results.

## 2. Scope

The foundation consists of the startup refusal mode (§4), the classes in `src/Security/` that SPEC-006 to SPEC-011 and SPEC-014 specify, the hardened diagnostics of the earlier `kcode security` and `kcode secret:scan` commands (F-01 to F-04), the hardening of the repository workflows (SPEC-012) and the regression and disclosure requirements (SPEC-013). All of it is on `main` and in no release (unreleased).

The foundation contains no scanner. The capabilities built on it are also unreleased, and their own guides describe them:

- [Unified security scan](../security/SECURITY-SCAN.md) and [Composer security provider](../security/COMPOSER-PROVIDER.md): the scanner adapters, the commands `kcode security:scan` and `kcode security:sca`, and their reports.
- [Supply-chain assurance](../security/SUPPLY-CHAIN.md): the verification of release provenance with GitHub artifact attestations.
- [Opt-in advanced checks](../security/ADVANCED-CHECKS.md): the container image scan and the authorized application scan, which relies on isolation the user provides.

## 3. Requirements

| ID | Requirement | Acceptance |
|---|---|---|
| F-01 | `kcode security` returns the exit code of the audit and does not describe an arbitrary failure as a finding. | Regression of the error path. |
| F-02 | The secret scanner behind `kcode secret:scan` ends with a non-zero exit code when a pattern cannot be evaluated. | A controlled error fixture, or review. |
| F-03 | A path in the diagnostics of the secret scanner cannot inject terminal control sequences or forged lines, and a matched secret value is never printed. | Regression of path escaping and of secret redaction. |
| F-04 | The findings of the secret scanner are sorted, so the diagnostics are reproducible. | Regression of the order. |
| F-05 | The explicit untrusted mode refuses a command before any executable project configuration is loaded and before anything is provisioned (§4). | Startup tests with a sentinel in `devkit.php`, and the PHAR smoke tests. |
| F-06 | A required provider that fails, times out, is cancelled, has no executable or writes malformed output cannot produce a pass. | A matrix with a synthetic provider. |
| F-07 | The capture of a direct child process is bounded in time and in combined output, with an explicit environment and cancellation. | Fixtures for timeout, output flood, environment and cancellation. |
| F-08 | The digest of a tool, supplied independently, is verified before the tool is executed on a protected host; nothing is substituted or installed implicitly. | Rejection of a tampered executable and of an unsafe path. |
| F-09 | Configuration and policy are strict and supplied by the caller: an unknown key is rejected, and the scanned project cannot override them. | Fixtures for parsing and for a digest mismatch. |
| F-10 | The finding, report and policy contracts are versioned and keep the execution status apart from the decision. | Round-trip and failure fixtures. |
| F-11 | The earlier trusted behavior and the PHAR distribution are preserved. | The CI and Code Quality workflows and the PHAR smoke tests. |
| F-12 | Evidence binds the revision, source, run and policy context the caller supplies, is checked against a digest expected independently, holds no raw provider output, and its verdict is recomputed on verification. | Fixtures for a changed context, a forged decision and a digest mismatch. |

## 4. Startup refusal mode

`bin/kcode` loads `src/Core/StartupTrust.php` and calls `StartupTrust::intercept()` before it looks for an autoloader. The decision is therefore taken before `composer.json` and `devkit.php` are read and before anything is provisioned. The mode is opt-in:

- `--untrusted`, anywhere before a literal `--`, or `KCODE_UNTRUSTED=1` selects untrusted mode. Either one is enough, and no option switches the mode off.
- `KCODE_UNTRUSTED` may be unset, empty, `0` or `1`. Any other value ends the process with exit code `2` and the message `Invalid KCODE_UNTRUSTED; expected 0 or 1.`
- When the remaining arguments are exactly `security:doctor`, the launcher prints the trust mode (`untrusted` or `legacy-trusted`), `Project execution: not performed` and `Security checks: not performed`, and ends with exit code `0`. The invocation is informational: it runs no project check.
- In untrusted mode every other invocation, `--help` and `--version` included, ends with exit code `2` and the message `Untrusted mode refuses project commands. Only security:doctor is available.`
- In every other case startup continues as it did before the mode existed.

## 5. Detailed specifications

| Specification | Subject |
|---|---|
| [SPEC-006](SPEC-006-bounded-provider-execution.md) | Execution of a provider as a direct child process with limits (F-07) |
| [SPEC-007](SPEC-007-provider-admission.md) | Admission of a provider executable by its SHA-256 (F-08) |
| [SPEC-008](SPEC-008-security-configuration.md) | The provider configuration of the owner (F-09) |
| [SPEC-009](SPEC-009-security-finding.md) | The normalized finding (F-10) |
| [SPEC-010](SPEC-010-security-policy-engine.md) | The policy and its evaluation (F-06, F-09, F-10) |
| [SPEC-011](SPEC-011-security-evidence.md) | The canonical evidence and its verification (F-10, F-12) |
| [SPEC-012](SPEC-012-ci-security-hardening.md) | The workflows of the repository |
| [SPEC-013](SPEC-013-security-regression-and-disclosure.md) | The regression of the foundation and the disclosure guidance |
| [SPEC-014](SPEC-014-security-orchestration.md) | The loading of owner documents and the run of the providers |

## 6. Limits

- Provider adapters are trusted code.
- The caller authenticates the configuration, its digest and the context of a run independently.
- The JSON Schemas are structural. A document that satisfies a schema is not thereby proven to pass the runtime checks.
- The metadata of a finding has to be sanitized by its adapter. There is no universal redaction guarantee.
- The foundation infers no trust automatically, is not a sandbox, does not scan untrusted projects and does not move the earlier commands onto the new classes.
- Passing the checks of §7 implies no security certification and no release.

## 7. Acceptance

Both preflights need Linux and PHP 8.4 or newer, and no Composer install:

```bash
php tests/security-regression.php
php tests/security-orchestrator.php
```

The startup mode and the secret scanner are covered by PHPUnit:

```bash
php bin/kcode test --filter='StartupTrustTest|QualityScriptCommandTest'
```

The CI and Code Quality workflows (`.github/workflows/ci.yml`, `.github/workflows/code-quality.yml`) run the preflights together with PHPUnit, PHPStan, Psalm, the style check and the PHAR build. The record listed under References names the revision on which they passed.

F-02 has no fixture: no test makes a pattern fail, and the requirement rests on review of `resources/quality/secret-scan.php`. F-01 has no test of its own: `tests/Integration/AssureCommandTest.php` observes the exit codes of `kcode security` through `kcode assure`.

## 8. References

- [ADR-011](../adr/ADR-011-security-architecture.md): the security architecture this foundation belongs to.
- [ADR-012](../adr/ADR-012-startup-trust-boundary.md): the decision behind the startup refusal mode and its prerequisites.
- [Security regression and acceptance](../security/SECURITY-REGRESSION.md): what the preflights cover and what they do not.
- [Foundation scope record](../security/P0-CLOSURE.md): the approved scope, the exclusions, the remaining operational obligations and the workflow runs.
