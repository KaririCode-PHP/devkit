# SPEC-009: Normalized security finding

Version: draft 0.1; partial P0.10 / F-10. [JSON Schema](../schema/security-finding-1.0.schema.json).

| ID | Requirement | Acceptance |
|---|---|---|
| NF-01 | Exact fields, version 1.0, immutable record, explicit null for unavailable classifications | Unknown/missing fields, type, round-trip and caller-reference isolation tests |
| NF-02 | Provider identity, declared version and SHA-256, rule, category, subject kind and occurrence token | Identity and classification fixtures |
| NF-03 | Relative lexical source path with positive line; non-source subject with null line | Absolute paths, traversal, control characters and invalid lines rejected |
| NF-04 | Severity unknown/info/low/medium/high/critical; confidence unknown/low/medium/high; optional CWE/CVE syntax | Invalid/unknown classification tests |
| NF-05 | Reported CVSS score stored as integer tenths 0–100 with vector; vector may be present without score | Invalid types/ranges and vector fixtures |
| NF-06 | Deterministic canonical JSON: lexically sorted fields, unescaped slashes, SHA-256 over ordered identity subset | Reordered record and round-trip checks |
| NF-07 | Exact record deduplication and deterministic order; preserve distinct providers and conflicting records | Duplicate, conflict, provider-version, provider and occurrence fixtures |

Identity subset in canonical key order: category, line, occurrence, provider, rule, schema_version, subject, subject_kind. Excludes severity, confidence, classifications and provider version/digest so observations can be associated without treating them as equivalent. Line changes can change identity; no cross-revision baseline semantics are promised. Occurrence tokens must distinguish separate findings at the same source location; adapters must not use secret values or hashes of secrets as tokens.

FindingSet.normalize is scoped to a single declared scan context (caller responsibility); exact full canonical JSON equality is the only deduplication criterion. Do not normalize across unrelated projects, revisions or runs before preserving context. Identical metadata cannot independently prove that two underlying reports describe one issue; retain raw count and protected evidence at adapter level.

Runtime validates an already decoded array, not raw JSON. A future decoder must reject duplicate keys and bound input size and counts before calling it. Interchange schema is structural and does not replace runtime validation. Current source paths use a deliberately restricted ASCII grammar; unsupported paths must be reported as adapter errors, not omitted. Non-source subject is an opaque label, not a validated package URL. CWE/CVE checks are syntactic only. CVSS vector syntax is bounded but metrics, completeness and score/vector consistency are not verified. Scores are provider-reported, not calculated.

No raw output, remediation prose, code excerpt or secret fields are admitted. This is data minimization, not a redaction guarantee: all adapter-provided strings must be reviewed for safe disclosure; provider digest is a declaration, not verified provenance. No scanner, policy engine, raw evidence bundle, JSON ingestion or CLI integration is introduced here.
