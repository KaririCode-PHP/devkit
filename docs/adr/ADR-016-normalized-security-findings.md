# ADR-016: Normalized security findings

**Status:** Accepted
**Date:** 2026-12-08

## Context

Each security tool reports in its own format and with its own scale of severity, and its output can contain secrets and excerpts of source code. A policy that read those reports directly would depend on every format, and it could not tell a tool that found nothing from a tool that failed. The architecture of KaririCode Devkit ([ADR-011](ADR-011-security-architecture.md)) therefore keeps findings apart from execution outcomes and from policy decisions.

## Decision

A finding is a versioned, immutable record of metadata, `Security\SecurityFinding`, separate from the operational outcome of an execution and from the policy decision.

- The record keeps the classification that the provider reported explicitly: severity, confidence, CWE, CVE and CVSS data. It does not assume that these values are valid, available or equivalent between providers.
- The identity of a finding is deterministic and scoped to its provider. Every finding carries an occurrence token that the provider defines and that holds no secret, so that several findings at one location do not have to share an identity.
- The fingerprint is the SHA-256 of a fixed subset of the canonical record that identifies the finding. It is not a suppression key, an authentication or a proof that two findings are equivalent.
- Within one scan scope, records are put in a normalized order and only records whose complete canonical form is identical are merged. Conflicting classifications, different revisions of a provider, different providers and different occurrences are all preserved.
- An empty set of findings does not mean that a control passed.
- The record holds no raw message, source excerpt, credential, free-form evidence or executable content. The adapter sanitizes every token and location, and it reports an unsupported or invalid result as an operational failure instead of discarding it silently.

## Consequences

- Restricting the characters of a field does not redact it. The model gives no guarantee of redaction: that depends on each adapter.
- The record is a narrow model. It is not a SARIF adapter, a vulnerability intelligence database or an evidence bundle. SARIF 2.1.0 is rendered from these records by `kcode security:scan`, `kcode security:image` and `kcode security:dast` (all unreleased), and evidence is a separate contract ([ADR-018](ADR-018-security-evidence-integrity.md)).
- Not implemented: semantic verification of CVSS data, lookup of CWE and CVE identifiers, references to remediation and to evidence, classifications with several identifiers, an identity that is stable across revisions, and correlation between providers.

## References

- [SPEC-009](../spec/SPEC-009-security-finding.md): the fields of the record, the rules of identity and the acceptance cases.
- [JSON Schema of a finding](../schema/security-finding-1.0.schema.json): the structure of the record.
- [Unified security scan](../security/SECURITY-SCAN.md): what each provider reports as a finding, and the SARIF output.
