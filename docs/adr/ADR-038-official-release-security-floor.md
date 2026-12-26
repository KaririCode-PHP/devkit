# ADR-038: Enforce the official release security floor

**Status:** Proposed
**Date:** 2026-12-26

## Context

Specification §24.2 and §24.3 define the mandatory provider coverage and
blocking threshold for KaririCode components. §32.2 governs the artifact
release gate. Owner-controlled diagnostic scans and general-purpose artifact
admission remain useful outside the official ecosystem.

## Decision

For a release expected from the official KaririCode-PHP GitHub organization,
apply the normative scan floor in addition to existing attestation and evidence
verification. The expected repository is checked by the provenance control;
GitHub owner names are case-insensitive. Both Composer audits, Psalm taint,
Gitleaks, at least one explicitly required provider for each rule scope, an
inventoried toolchain with manifest, and a medium-or-stricter policy are required.
All required providers must complete, including both engines when specified.
No provider is substituted. Missing coverage is incomplete, never passed.

General-purpose third-party artifact admission retains its documented
owner-policy behavior. The security-scan control does not certify the separate
fail-closed test suite, secret-scanner self-test, threat model, ASVS or other
release controls.

## Evidence

The release admission unit tests cover missing and optional provider controls,
the policy threshold, inventory, case-insensitive identity, each permitted
engine pairing and the absence of fallback. Existing third-party integration
fixtures retain their original contract.

## References

- Specification §24.1–§24.4 and §32.2.
- [ADR-029](ADR-029-release-from-a-signed-tag.md).
- [ADR-037](ADR-037-explicit-opengrep-rule-provider.md).
- [Release admission](../security/SUPPLY-CHAIN.md).
