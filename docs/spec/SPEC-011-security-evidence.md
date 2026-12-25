# SPEC-011: Canonical security evidence

**Version:** 1.0
**Status:** Normative
**Date:** 2026-12-08 (revised 2026-12-10)

## 1. Purpose

This specification defines the evidence document of one security run of KaririCode Devkit: a canonical JSON envelope that binds the provider reports and the policy decision to the context the caller declares, and the verification that recomputes the decision from it. It details requirement F-12 and the report part of F-10 of [SPEC-005](SPEC-005-security-foundation.md).

## 2. Scope

Covers `SecurityEvidence` in `src/Security/` and the structural [JSON Schema](../schema/security-evidence-1.0.schema.json) of the envelope. Both exist since 1.4.0.

The evidence is canonical bytes that are checked against a digest. It is not a signature.

## 3. Envelope

The envelope is a JSON object with four keys in this order:

| Key | Content |
|---|---|
| `context` | `schema_version` (`1.0`), `revision`, `source_sha256`, `dirty`, `run_id`, `configuration_sha256` and `policy_sha256`, in this order. |
| `scope` | The SHA-256 of the encoded `context`. |
| `reports` | One record for each provider report, with `provider`, `version`, `sha256`, `scope`, `status` and `findings`, in this order. |
| `decision` | `passed` and `reasons`, as the policy engine returns them ([SPEC-010](SPEC-010-security-policy-engine.md)). |

`revision` is 40 or 64 lowercase hexadecimal characters, `source_sha256` is 64, `run_id` is 32, and `dirty` is a boolean.

`configuration_sha256` is the SHA-256 of the encoding of `schema_version`, `required` and `providers` as `SecurityConfiguration` normalizes them ([SPEC-008](SPEC-008-security-configuration.md)): the required ids sorted, the providers keyed by their sorted ids, and each provider with the fields `version`, `path`, `sha256`, `timeout_ms` and `output_bytes` in this order. `policy_sha256` is the SHA-256 of the encoding of `schema_version` and `minimum_blocking_severity`, in this order. Both are digests of normalized values, not of the files the owner wrote.

A finding is its canonical record ([SPEC-009](SPEC-009-security-finding.md)). The findings of a report and the report records are each sorted by their encoded bytes, and duplicates are retained.

The canonical encoding is PHP `json_encode()` with `JSON_THROW_ON_ERROR` and `JSON_UNESCAPED_SLASHES` and the fixed field order that `SecurityEvidence` emits. It is not a general implementation of RFC 8785. Bytes that were encoded again with whitespace or with another key order are refused.

For security configuration 1.1, append the normalized `composer_transport`
object to the canonical configuration before hashing. Configuration 1.0
retains its existing byte representation. The evidence envelope remains 1.0;
verification recomputes the digest from the authenticated owner configuration
and refuses any mismatch, including a change in transport or endpoint.

## 4. Requirements

| ID | Requirement | Acceptance |
|---|---|---|
| EV-01 | The scope binds the declared revision (40 or 64 lowercase hexadecimal characters), the SHA-256 of the source, the dirty flag, the run id (32 lowercase hexadecimal characters) and the digests of the configuration and of the policy. | Change each input of the context. |
| EV-02 | Every report and every finding is preserved, duplicates included, and the canonical records are sorted lexically. | Reordered input and a duplicate report. |
| EV-03 | Verification recomputes the result of the policy. A successful verification is distinct from a passing policy. | Evidence with a missing report, a timeout and blocking findings. |
| EV-04 | Verification requires a separate expected SHA-256 and the exact canonical reconstruction of the bytes. | Changed bytes, duplicate keys, a forged decision and extra fields. |
| EV-05 | Reports and findings are reconstructed through their validating constructors, and evidence presented under another trusted context is rejected. | A wrong revision, source, policy, configuration, dirty state and run. |
| EV-06 | Evidence holds at most 8388608 bytes (8 MiB), 64 reports and 10000 findings in total, and is decoded to a depth of at most 16. | Oversized bytes and counts. |
| EV-07 | Raw scanner output and executable paths stay out of the envelope. | Review of the normalized contract. Sanitization by the adapter is required. |
| EV-08 | The configuration digest binds the exact normalized transport for configuration 1.1 while preserving the original digest for 1.0. | Change transport mode or endpoint; reject mismatched evidence. |

## 5. Operations

| Method | Effect |
|---|---|
| `scope()` | Returns the scope of a context. |
| `create()` | Builds the canonical bytes from the context and the reports, and evaluates the policy for the `decision`. |
| `verify()` | Checks the bytes against the expected SHA-256, restores the reports, rebuilds the canonical bytes under the expected context, compares them exactly and returns the recomputed decision. |
| `reports()` | Reads the reports an evidence document records. It bounds the bytes, the depth and the counts, and it does not verify. |
| `declaredContext()` | Reads the revision, the source digest, the dirty flag and the run id a document declares. It does not verify. |

`scope()`, `create()` and `verify()` take the context as one `EvidenceContext` (since 1.5.0; in 1.4.0 they took its values as separate arguments): the owner configuration and policy, the `ScannedSource` of [SPEC-014](SPEC-014-security-orchestration.md) and the run id.

`verify()` returns the recomputed decision or raises `InvalidArgumentException`. A caller must not map any error to a pass. The value the caller supplies as the expected digest is the SHA-256 of the complete canonical envelope, obtained apart from the evidence.

## 6. Obligations of the caller

- Authenticate the configuration, the policy, the expected digest and the source of the reports independently.
- Obtain the revision, the dirty state and the source digest by trusted measurement.
- Use a fresh run id, for example `bin2hex(random_bytes(16))`, and never reuse one for an unrelated run. The orchestrator generates one for each run ([SPEC-014](SPEC-014-security-orchestration.md)).

## 7. Limits

- The calculation of the source digest and the prevention of replay are not implemented.
- A forged report that is consistent in itself and arrives with a digest the caller newly trusts is outside this integrity check.
- A verified evidence document does not establish that a scan was complete, and it is not a security certification.
- The envelope carries no signature, no digest of a raw report, no rule or database version of a provider and no timestamp. Git provenance is not measured independently, storage is not authenticated, and nothing guarantees redaction.
- The runtime does not validate a document against the JSON Schema.
- Building the canonical bytes is capped by counts and by the final size. That is not a quota on total memory.

The commands built on the foundation write and check evidence: `kcode security:scan --json` writes it, and `kcode security:release` and `kcode assure` verify it ([Unified security scan](../security/SECURITY-SCAN.md), [Supply-chain assurance](../security/SUPPLY-CHAIN.md), [CLI reference](../CLI.md)). The knowledge export of `kcode docs:export` does not include it.

## 8. Acceptance

```bash
php bin/kcode test --filter=SecurityEvidenceTest
php tests/security-regression.php
php tests/security-orchestrator.php
```

`SecurityEvidenceTest` holds the fixtures of EV-01 to EV-06, except that no fixture adds an extra field (EV-04). `tests/security-regression.php` checks a changed byte, a forged decision and another run id. `tests/security-orchestrator.php` checks another run id, and that the error output of a provider does not reach the evidence (EV-07).

The draft of this specification recorded one local validation on PHP 8.4.24: a syntax lint and 51 standalone evidence checks passed, and 65 earlier policy checks were rerun in the same invocation. Those standalone checks are not in the repository. The draft also recorded four PHPUnit test methods; the class has since gained the tests of `reports()` and `declaredContext()`. PHPUnit, PHPStan, Psalm, the style check and the PHAR build run in the CI workflow. The `PHAR Build Smoke Test` job of `.github/workflows/ci.yml` validates the evidence files of the real-tool regressions against the JSON Schema; nothing establishes that the schema and the runtime checks are equivalent.

## 9. References

- [ADR-018](../adr/ADR-018-security-evidence-integrity.md): the decision behind canonical evidence and independent verification.
- [SPEC-005](SPEC-005-security-foundation.md): the requirements of the foundation and its limits.
- [Unified security scan](../security/SECURITY-SCAN.md): the evidence file of `kcode security:scan` and how its digest reaches a consumer.
