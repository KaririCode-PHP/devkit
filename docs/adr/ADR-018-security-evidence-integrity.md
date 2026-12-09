# ADR-018: Canonical security evidence and independent verification

**Status:** Accepted
**Date:** 2026-12-08

## Context

A policy decision ([ADR-017](ADR-017-fail-closed-security-policy.md)) is useful after the scan, to a release gate or to a consumer of the project, only if it can be tied to the source and to the run it was taken for, and if a change to the record can be detected. The result that a command prints offers neither. KaririCode Devkit therefore writes the decision and the reports behind it as one canonical document.

## Decision

`Security\SecurityEvidence` builds and verifies a canonical JSON document for a scan.

- The scan scope is bound to a declared Git revision, the digest of the source, a flag for uncommitted changes, a run identifier, the digest of the normalized owner configuration and the digest of the policy.
- The document is generated deterministically from the normalized reports and from a policy decision that is computed again when the document is built. Every report and every finding is kept, duplicates included, and the canonical records are sorted.
- Verification requires an expected digest and an expected context that are supplied independently of the document. It decodes the document, restores and validates its records, evaluates the policy again and rebuilds the canonical bytes. Any mismatch is rejected, a duplicate property and formatting that is not canonical included.
- A valid document can hold a failed policy decision. Verification is not approval.

## Consequences

- A digest does not authenticate a publisher and does not prove that a scan ran. The scope and digest checks cannot stop an attacker who controls the trusted inputs from forging the whole document.
- The expected digest has to come from a protected anchor outside the document. A digest is never trusted only because it travels with the same untrusted document.
- The trusted caller obtains the source identity, the expected digest, the policy, the configuration and a fresh run identifier independently, and authenticates how the reports were produced.
- Uncommitted changes are recorded explicitly, and this contract does not forbid them. A consumer of the evidence decides: `kcode security:release` (unreleased) refuses evidence of a source with uncommitted changes.
- The document holds no raw output, no digest of a raw report, no signature, no timestamp and no identity of an advisory database.
- Devkit does not inspect Git and does not hash the source tree for the evidence. The revision and the state are values that the caller declares, and so is the digest of the source in `security:sca` and `security:scan`.
- The evidence is produced and consumed from the command line (all commands unreleased). `security:sca` prints it; `security:scan`, `security:image` and `security:dast` write it with `--json`. `security:dependencies` reads it without verifying it.
- `security:release` and `assure --verify` verify the evidence under the owner documents and against a revision that the caller supplies. The expected digest comes from the caller: directly for `security:release`, and through the digest of the assurance summary for `assure --verify`. Both read the run identifier from the document, and `security:release` also reads the source digest from it, so these values are checked for consistency, not against an independent source.
- No replay store exists. The orchestrator generates a fresh run identifier for every scan, but because verification reads the identifier from the document, a valid document that is presented again for the same revision is not detected as a replay.

## References

- [SPEC-011](../spec/SPEC-011-security-evidence.md): the contents of the document, the verification rules and the acceptance cases.
- [JSON Schema of the evidence](../schema/security-evidence-1.0.schema.json): the structure of the document.
- [Unified security scan](../security/SECURITY-SCAN.md): how a scan writes its evidence.
- [Supply-chain assurance](../security/SUPPLY-CHAIN.md): how the release admission and the dependency review use evidence.
