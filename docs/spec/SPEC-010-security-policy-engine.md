# SPEC-010: Security policy engine

Version: draft 0.1. Partial P0.11 / F-06, F-09 and F-10.

| ID | Requirement | Acceptance |
|---|---|---|
| PE-01 | Exact policy keys and schema version; threshold info/low/medium/high/critical | Invalid version, unknown fields and invalid threshold |
| PE-02 | All required providers have one report; no implicit pass on missing or duplicate | Empty and duplicate report fixtures |
| PE-03 | All submitted reports must be registered and match version, digest and scope | Wrong pin, scope and unknown provider fixtures |
| PE-04 | Only complete adapter status is eligible; all other states block | Every ScanStatus case |
| PE-05 | Finding origin must match report provider/version/digest | Cross-provider and wrong pin finding fixtures |
| PE-06 | Severity at or above threshold blocks; unknown always blocks; confidence cannot waive | Severity matrix and low-confidence high finding |
| PE-07 | Sorted unique reason codes; exact canonical finding digest; no raw report text | Input order and duplicate finding fixtures |
| PE-08 | Bounded report metadata and immutable finding list | Invalid metadata and reference isolation |

Policy example: `{"schema_version":"1.0","minimum_blocking_severity":"high"}`. Structural [JSON Schema](../schema/security-policy-1.0.schema.json). SecurityPolicy.fromArray accepts already decoded, trusted data; it is not a raw JSON parser. There is no default threshold: the owner selects one explicitly. No exception or policy override is accepted. Required providers come from SecurityConfiguration; the optional providers may be absent but any submitted optional report must also pass. Required and optional not_applicable reports block until independently reviewed applicability rules exist.

ProviderScanReport status is adapter-level complete/error/timeout/unavailable/skipped/inconclusive/not_applicable. Complete means adapter-asserted complete normalized output, not merely zero exit code. Maximum 64 reports per evaluation and 10000 findings per report; no total evidence resource guarantee. The expected scope is a caller-supplied lowercase 64-character SHA-256 token, intended to identify one fresh run and its target and policy. Equality is not authentication. The report pin is a declaration checked for consistency, not independent provenance.

Result: passed only if reasons is empty. Reasons are missing, duplicate, unregistered, pin_mismatch, scope_mismatch, incomplete, finding_origin_mismatch, blocking_finding, with provider ID and where relevant status or full canonical record digest. Invalid constructor or evaluation input raises an exception; an orchestration boundary MUST convert it to a non-passing result, never catch and return success. Finding hashes are diagnostic identifiers, not authorized suppression keys.

Future work: authenticated loader and precedence, actual adapter status mapping, evidence-bound run identity, validated applicability, authorized expiring exceptions, baseline handling and CLI quality gates. No raw output parser or scanner is introduced. No guarantee of universal detection, fresh reports or proof of scan completion from this model alone.

Local validation on PHP 8.4.24: syntax checks on the four production files and 65 explicit standalone checks against the preceding configuration/finding implementations. Permanent PHPUnit fixtures added; full PHPUnit/static analysis/style/PHAR and schema validator checks remain pending.
