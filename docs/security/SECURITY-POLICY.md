# Security policy and evidence

Draft contract. Policy is declarative JSON, schema-versioned, with unknown keys rejected. Trusted owner policy must not be weakened by an untrusted checkout. Required controls fail closed on unavailable, timeout, malformed output, inconclusive or skipped execution. Not applicable requires an explicit applicability rule and evidence.

Separate provider execution outcome (completed, error, timeout, skipped, unsupported) from policy decision (pass, fail, inconclusive, not applicable). Findings retain provider, rule, severity, confidence, location, CWE/CVE/CVSS when available, stable fingerprint, remediation and provenance. Unknown severity stays unknown; do not fabricate CVSS. Deduplicate only with documented equivalence. Exceptions require owner, rationale, scope, expiry and review; never suppress operational errors. Reports must redact credential values and restrict paths and disclosure.

Evidence envelope: schema, exact source revision and dirty-state indication, policy digest, tool/rule/database versions and digests, run identity, applicability, execution outcomes, normalized findings, raw-report digest, decision and limitations. Distinguish deterministic normalized content digest from run-specific timestamps. Verify all digests independently; unsigned hashes are integrity checks, not authenticity. JSON and SARIF are proposed output adapters. No policy engine or schema implementation is claimed in this slice.

Initial configuration candidate: [SPEC-008](../spec/SPEC-008-security-configuration.md) defines the owner-supplied provider manifest. The parser and schema do not implement severity thresholds, exceptions, trusted loading or the policy engine. No merging is supported.

Initial finding candidate: [SPEC-009](../spec/SPEC-009-security-finding.md) defines structural metadata and conservative record normalization. Reported severity and confidence remain separate from policy; unknown is not an approval. No raw output is stored in the record, but provider-supplied strings require sanitization. Evidence and policy evaluation are not yet implemented.
