# SPEC-013: Security regression and vulnerability disclosure

**Version:** 0.2
**Status:** Draft
**Date:** 2026-12-08

## 1. Purpose

This specification states two sets of requirements of KaririCode Devkit: the regression that runs the security foundation end to end with a synthetic provider, and the published guidance for reporting and handling a vulnerability.

## 2. Scope

Covers `tests/security-regression.php`, the step of `.github/workflows/ci.yml` that runs it, the root `SECURITY.md` and `docs/security/VULNERABILITY-RESPONSE.md`. The regression and the foundation it exercises exist since 1.4.0.

These requirements imply no scanner, no activation of a reporting channel, no release and no signature.

## 3. Requirements

| ID | Requirement | Acceptance |
|---|---|---|
| RG-01 | The regression is an integration preflight without dependencies, for Linux and PHP 8.4 or newer. | Run `php tests/security-regression.php`. It ends with a non-zero exit code on a failure. |
| RG-02 | A synthetic provider passes through admission, execution, finding, policy and evidence. | Clean and blocking cases. |
| RG-03 | A missing, denied, malformed, incomplete or duplicate report never passes. | The matrix of negative fixtures. |
| RG-04 | A wrong digest, a forged decision and a changed run are rejected. | The negative fixtures of the evidence. |
| RG-05 | The existing CI workflow runs the preflight after installing the official Contract, and no workflow was added for it. | Inspection of the workflow and of an actual run. |
| VD-01 | A public security policy gives guidance for reporting a vulnerability privately. | The root `SECURITY.md` and the link to it in `README.md`. |
| VD-02 | A process covers triage, remediation, coordinated disclosure and regression. | Review of the process by the maintainer. |
| VD-03 | Private reporting, a confidential fallback and staffing are confirmed. | An operational responsibility of the maintainer, not a software gate. |
| RG-06 | The foundation as a whole is approved only with measured evidence and preserved compatibility. | The gates in [Security regression and acceptance](../security/SECURITY-REGRESSION.md). |

## 4. Regression

`tests/security-regression.php` loads the classes of `src/Security/` with its own autoloader, so it runs before `composer install`. It uses the PHP binary that runs it as the synthetic provider, pinned by a digest computed for the test only, and it stops at the first failed check with an uncaught exception.

It covers a clean run and a clean evidence document; a finding of high and of unknown severity; malformed output, a non-zero exit code and output on `stderr`; a timeout; an output overflow, whose partial data is discarded; a wrong pin; a missing and a duplicate report; deduplication that keeps conflicting classifications; changed bytes, a forged decision under a new digest and another run id.

The step `Security integration preflight` of the `Quality Pipeline` job in `.github/workflows/ci.yml` runs after dependency installation so it can load the official Contract. It also runs `tests/security-orchestrator.php` ([SPEC-014](SPEC-014-security-orchestration.md)) and `tests/security-composer.php`.

The script validates no real scanner, no isolation of a hostile process, no publisher identity and no general redaction.

## 5. Disclosure

`SECURITY.md` states which versions receive fixes, asks reporters not to open a public issue, and names private vulnerability reporting and a confidential fallback. `docs/security/VULNERABILITY-RESPONSE.md` describes the handling of a report from receipt to review.

VD-03 cannot be met by the repository. Private vulnerability reporting is enabled for the repository since 2026-12-09, and the maintainer handles the reports; `docs/security/VULNERABILITY-RESPONSE.md` states that no confidential fallback channel is confirmed, and `SECURITY.md` asks a reporter who cannot use the form to request a confidential route from a maintainer.

## 6. Acceptance

```bash
php tests/security-regression.php
```

The script needs Linux and PHP 8.4 or newer. RG-05 is checked by reading `.github/workflows/ci.yml`. VD-01 and VD-02 are checked by reading the two documents, and VD-03 by the maintainer.

## 7. References

- [Security regression and acceptance](../security/SECURITY-REGRESSION.md): the preflights, what they cover and the regressions of the capabilities built on the foundation.
- [Coordinated vulnerability response](../security/VULNERABILITY-RESPONSE.md): the process a report goes through.
- [Security policy](../../SECURITY.md): how to report a vulnerability and what to expect.
- [Foundation scope record](../security/P0-CLOSURE.md): the revision and the workflow runs on which the foundation was approved.
