# ADR-011: Evidence-driven security architecture

**Status:** Accepted
**Date:** 2026-12-08

## Context

KaririCode Devkit already had three security commands: `kcode security` (Composer audit), `kcode secret:scan` (a heuristic search for credential patterns) and `kcode sbom`. Each is useful on its own, but they share no model of trust, of findings or of policy: nothing states which project a command may execute, what a finding is, or when a result blocks. The shared toolchain is not a sandbox: the project configuration and the tools that Devkit runs execute as trusted code.

## Decision

Extend the existing contracts step by step instead of replacing them. Each element has its own record:

- an explicit trust context ([ADR-012](ADR-012-startup-trust-boundary.md));
- bounded execution of providers, after their executable is admitted ([ADR-013](ADR-013-bounded-provider-execution.md), [ADR-014](ADR-014-pinned-provider-admission.md));
- normalized outcomes, with findings kept apart from the result of an execution ([ADR-016](ADR-016-normalized-security-findings.md));
- a declarative policy that the consumer owns ([ADR-015](ADR-015-declarative-security-configuration.md), [ADR-017](ADR-017-fail-closed-security-policy.md));
- evidence bound to a source revision ([ADR-018](ADR-018-security-evidence-integrity.md)).

The core keeps zero dependencies, and adoption stays independent of any framework. Mature scanners are integrated as optional adapters and are not reimplemented. Research on semantic analysis stays experimental. The legacy commands keep their behavior, and quality is not conflated with security: `kcode quality` runs no security check.

## Alternatives considered

- Bundling every scanner increases the exposure to the supply chain and the runtime requirements of every installation.
- Requiring a hosted service takes away the ability to operate independently.
- Building a native analyzer first had no comparative evidence to support it.

None of the three is the default architecture.

## Consequences

- Every provider costs integration work before it is admitted: a pinned version, a license review, tests of its output schema and of its error paths, and measured performance.
- Adapters exist for Composer audit, Psalm taint analysis, Gitleaks, Semgrep, Trivy and OWASP ZAP, behind `security:sca`, `security:scan`, `security:image` and `security:dast` (all unreleased). These commands download and install none of the tools: the owner installs them and pins their digests.
- Trust is not detected or enforced automatically. The default mode trusts the project; the untrusted startup mode (unreleased) refuses commands and runs no check. Running project commands on a project that is not trusted is not supported.
- Devkit holds no signing key and signs nothing. Provenance relies on GitHub artifact attestations: the release workflow attests the PHAR, and `kcode security:release` (unreleased) verifies an attestation with a pinned GitHub CLI. Releases up to 1.3.1 carry no attestation.
- The experiment in semantic analysis was measured against the existing providers and was not promoted. It stays under `tests/Research/` and no command uses it.

## References

- [SPEC-005](../spec/SPEC-005-security-foundation.md): the requirements of the foundation and how each one is checked.
- [Security architecture](../security/SECURITY-ARCHITECTURE.md): the components and how they connect.
- [Foundation scope record](../security/P0-CLOSURE.md): what was kept, what was removed and what is not supported.
- [Supply-chain assurance](../security/SUPPLY-CHAIN.md): provenance verification and release artifacts.
- [PHP security research](../research/PHP-SECURITY-RESEARCH.md): the experiment in semantic analysis and its measurements.
