# SPEC-009: Normalized security finding

**Version:** 1.0
**Status:** Normative
**Date:** 2026-12-08

## 1. Purpose

This specification defines the record in which KaririCode Devkit holds one finding of a security provider: its fields, its canonical form, its identity, and the way a set of findings is deduplicated. It details the finding part of requirement F-10 of [SPEC-005](SPEC-005-security-foundation.md).

## 2. Scope

Covers `SecurityFinding` and `FindingSet` in `src/Security/` and the [JSON Schema](../schema/security-finding-1.0.schema.json) of the record. They exist since 1.4.0.

The record holds normalized metadata only. It contains no scanner, no policy and no evidence: adapters produce findings ([SPEC-014](SPEC-014-security-orchestration.md)), the policy engine judges them ([SPEC-010](SPEC-010-security-policy-engine.md)) and the evidence envelope carries them ([SPEC-011](SPEC-011-security-evidence.md)).

## 3. Record

A finding has exactly the fields of this table. Every field is present, and a classification that is not available is `null`.

| Field | Value |
|---|---|
| `schema_version` | `1.0` |
| `provider` | The provider id, matching `[A-Za-z0-9][A-Za-z0-9._:+-]{0,127}`. |
| `provider_version` | The declared version of the provider, in the grammar of `provider`. |
| `provider_sha256` | The declared SHA-256 of the provider executable: 64 lowercase hexadecimal characters. |
| `rule` | The rule id of the provider, in the grammar of `provider`. |
| `category` | `sast`, `sca`, `secret`, `configuration`, `infrastructure` or `other`. |
| `subject_kind` | `source`, `package` or `control`. |
| `subject` | 1 to 1024 bytes. For `source`, a relative path whose segments use `A-Z a-z 0-9 . _ + @ -`, without a `.` or `..` segment. For the other kinds, a label matching `[A-Za-z0-9][A-Za-z0-9._:/@+~-]{0,1023}`. |
| `line` | For `source`, an integer from 1 to 2147483647. For the other kinds, `null`. |
| `occurrence` | A token that tells apart separate findings at one location, in the grammar of `provider`. |
| `severity` | `unknown`, `info`, `low`, `medium`, `high` or `critical`. |
| `confidence` | `unknown`, `low`, `medium` or `high`. |
| `cwe` | `null`, or `CWE-` followed by 1 to 9 digits without a leading zero. |
| `cve` | `null`, or `CVE-`, four digits, `-` and 4 to 16 digits. |
| `cvss_tenths` | `null`, or the reported CVSS score in tenths: an integer from 0 to 100. A score requires `cvss_vector`. |
| `cvss_vector` | `null`, or a CVSS 3.0, 3.1 or 4.0 vector with 1 to 40 metrics. A vector may be present without a score. |

## 4. Requirements

| ID | Requirement | Acceptance |
|---|---|---|
| NF-01 | The record has exactly the fields of §3 and the version `1.0`, is immutable, and holds an explicit `null` for a classification that is not available. | Tests for unknown and missing fields, types, the round trip and the isolation from references the caller keeps. |
| NF-02 | The record names the provider, its declared version and SHA-256, the rule, the category, the subject kind and an occurrence token. | Identity and classification fixtures. |
| NF-03 | A source finding has a relative lexical path and a positive line. Any other subject has a `null` line. | Absolute paths, traversal, control characters and invalid lines are rejected. |
| NF-04 | The severity is `unknown`, `info`, `low`, `medium`, `high` or `critical`, the confidence is `unknown`, `low`, `medium` or `high`, and CWE and CVE are optional and checked for syntax. | Tests for invalid and unknown classifications. |
| NF-05 | A reported CVSS score is stored as integer tenths from 0 to 100 together with its vector. A vector may be present without a score. | Fixtures for invalid types, ranges and vectors. |
| NF-06 | The canonical JSON is deterministic: the fields are in lexical order and slashes are not escaped. The fingerprint is the SHA-256 of the ordered identity subset. | Checks with a reordered record and with a round trip. |
| NF-07 | Deduplication removes exact duplicate records only and returns a deterministic order. Records of distinct providers and conflicting records are preserved. | Fixtures for a duplicate, a conflict, another provider version, another provider and another occurrence. |

## 5. Canonical form and identity

`SecurityFindingRecord::canonicalJson()` encodes the record with its keys in lexical order and with `JSON_UNESCAPED_SLASHES`.

`SecurityFinding::fingerprint()` is the SHA-256 of the JSON encoding of the identity subset, in canonical key order: `category`, `line`, `occurrence`, `provider`, `rule`, `schema_version`, `subject`, `subject_kind`. The subset leaves out the severity, the confidence, the CWE, CVE and CVSS classifications and the version and digest of the provider, so two observations can be associated without being treated as equivalent.

A changed line changes the identity, and no baseline semantics across revisions are promised. The occurrence token has to tell apart separate findings at the same source location. An adapter must not use a secret value, or the hash of a secret, as a token.

## 6. Deduplication

`FindingSet::normalize()` keeps one finding for each distinct canonical JSON and returns the findings sorted by that JSON. Equality of the complete canonical JSON is the only criterion.

The caller applies it to the findings of one declared scan context. Findings of unrelated projects, revisions or runs must not be normalized together before their context is preserved. Identical metadata does not prove that two reports of a tool describe one issue: an adapter that needs the raw count or protected evidence keeps them itself.

## 7. Limits of validation

- `SecurityFindingReader::read()` validates a decoded array, not raw JSON. A caller that decodes raw JSON has to bound the size and the counts of its input and to reject duplicate keys. `SecurityEvidence` is the decoder in this repository: `reports()` bounds the bytes, the nesting depth and the counts, and `verify()` rejects duplicate keys through exact canonical reconstruction (SPEC-011).
- The JSON Schema is structural and does not replace the runtime validation.
- The path grammar of a source subject is deliberately restricted to ASCII. An adapter reports a path it cannot express as an error. It does not omit the finding.
- A subject that is not a source path is an opaque label, not a validated package URL.
- CWE and CVE are checked for syntax only.
- The syntax of a CVSS vector is bounded, but its metrics, its completeness and its consistency with the score are not verified. A score is the one the provider reported. It is not calculated.

## 8. Data minimization

The record admits no raw output, no remediation prose, no code excerpt and no secret field. This is data minimization, not a redaction guarantee: every string an adapter supplies has to be reviewed for safe disclosure. The digest of the provider is a declaration, not verified provenance.

## 9. Acceptance

```bash
php bin/kcode test --filter=SecurityFindingTest
```

`SecurityFindingTest` holds the fixtures of NF-01 to NF-07, except that no fixture removes a field (NF-01). The `PHAR Build Smoke Test` job of `.github/workflows/ci.yml` validates the evidence files of the real-tool regressions against the evidence schema, which refers to the finding schema.

## 10. References

- [ADR-016](../adr/ADR-016-normalized-security-findings.md): the decision behind the normalized finding.
- [SPEC-005](SPEC-005-security-foundation.md): the requirements of the foundation and its limits.
- [Unified security scan](../security/SECURITY-SCAN.md): what each provider reports as a finding.
