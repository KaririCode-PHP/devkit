# ADR-016: Normalized security findings

Status: Proposed; implementation candidate. Date: 2026-12-08.

## Decision

Separate findings from operational execution outcomes and policy decisions. Introduce a versioned immutable metadata record and deterministic provider-scoped identity. Retain explicitly reported severity, confidence, CWE/CVE and CVSS metadata without assuming validity, availability or equivalence across providers. Require a non-secret provider-defined occurrence token so multiple findings at one location need not share an identity.

Fingerprint is SHA-256 over a fixed canonical identity subset; not a suppression key, authentication or proof of equivalence. Normalize ordering and remove only identical complete canonical records within one scan scope. Preserve conflicting classifications, provider revisions and distinct providers or occurrences. Do not infer a passed control from an empty set.

No raw messages, source excerpts, credentials, freeform evidence or executable content in this record. Adapter must sanitize all tokens/locations and must report unsupported or invalid results as operational failures, not silently discard them. The model does not guarantee redaction merely by restricting characters.

## Consequences

This is a narrow initial model, not a complete SARIF adapter, vulnerability intelligence database or evidence bundle. Semantic CVSS verification, CWE/CVE lookup, rich remediation and evidence references, multi-identifier classifications, stable cross-revision identity and cross-provider correlation remain open. See [SPEC-009](../spec/SPEC-009-security-finding.md).
