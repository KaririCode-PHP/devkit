# SPEC-011: Canonical security evidence

Version: draft 0.1. Partial P0.12 / F-10 and F-12. [Structural JSON Schema](../schema/security-evidence-1.0.schema.json).

| ID | Requirement | Acceptance |
|---|---|---|
| EV-01 | Scope binds declared revision (40 or 64 lowercase hex), source SHA-256, dirty flag, run ID (32 hex), configuration and policy digests | Change each context input |
| EV-02 | Preserve every report and finding including duplicates; sort canonical records lexically | Reorder input, duplicate report |
| EV-03 | Recompute policy result; verification success is distinct from a passing policy | Missing, timeout, blocking findings |
| EV-04 | Require separate expected SHA-256 and exact canonical reconstruction | Changed bytes, duplicate keys, forged decision, extra fields |
| EV-05 | Reconstruct validated reports and findings; reject wrong trusted context | Wrong revision, source, policy, config, dirty state and run |
| EV-06 | Max 8 MiB serialized bytes, 64 reports, 10000 aggregate findings, JSON decode depth 16 | Oversized bytes and counts |
| EV-07 | Keep raw scanner output and executable paths out of envelope | Review normalized contract; adapter sanitization required |

Canonical encoding is PHP JSON_THROW_ON_ERROR with JSON_UNESCAPED_SLASHES and fixed field order as emitted by SecurityEvidence, not a general RFC 8785 implementation. Configuration digest uses sorted required IDs and provider IDs from SecurityConfiguration, with fixed provider field order. Scope is SHA-256 over context bytes. Report and finding lists are sorted by canonical encoded bytes; duplicates are retained. The external manifest value is SHA-256 of the complete canonical envelope, supplied independently to verify. Re-encoding with whitespace or another key order is not accepted.

Caller obligations: independently authenticate the configuration, policy, digest and report source; obtain revision, dirty state and source digest by trusted measurement; use a fresh run ID, e.g. bin2hex(random_bytes(16)); never reuse a run ID for unrelated runs. Source digest calculation and replay prevention are not implemented. Verify returns the recomputed policy decision or raises; no error can be mapped to pass by an orchestrator. A self-consistent forged report with a newly trusted digest is outside this integrity check. Evidence verification alone is not scan completeness or security certification.

No signatures, raw-report digests, provider rule/database versions, independently measured Git provenance, timestamps, authenticated storage, full schema validation, redaction guarantee, CLI or knowledge export integration yet. Canonical construction has count and final byte caps but is not a total memory quota.

Validation: PHP 8.4.24 syntax lint and 51 standalone evidence checks passed; 65 previous policy checks rerun in the same invocation. Four PHPUnit test methods added. Full PHPUnit, PHPStan, Psalm, style, schema equivalence and PHAR gates pending.
