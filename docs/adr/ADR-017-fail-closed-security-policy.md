# ADR-017: Fail-closed security policy evaluation

**Status:** Accepted
**Date:** 2026-12-08

## Context

A gate that looks only at whether a process finished cannot tell a scan that found nothing from a scan that did not run. A missing tool, a timeout or output that cannot be interpreted must not pass as a clean result. In KaririCode Devkit the decision is therefore taken from normalized reports ([ADR-016](ADR-016-normalized-security-findings.md)) and never from the raw output of a scanner.

## Decision

`Security\SecurityPolicyEngine` decides from three inputs: the owner-supplied `SecurityConfiguration` ([ADR-015](ADR-015-declarative-security-configuration.md)), which is the source of the required providers and of their pins; a separately versioned declarative policy, `SecurityPolicy`, which holds a severity threshold; and a scan report for each provider, whose status describes the scan as its adapter interpreted it, not the process.

- A completed process is not a completed scan. Only a trusted adapter can state that the output of its tool is complete and was interpreted.
- Every required provider must supply exactly one report, from a registered provider, that matches the expected scope and the declared pin. Every report that is submitted must satisfy the same rules, the report of an optional provider included. An optional provider may be absent.
- A finding blocks when its severity reaches the threshold or is unknown. Confidence does not lower severity.
- Every status other than `complete` blocks, `not_applicable` included. So do a finding whose origin does not match its report and a duplicate report.
- No interface to suppress a finding or to grant an exception exists.

The engine returns a deterministic decision with sorted diagnostic codes and no raw scanner output. The reason for a blocking finding is bound to the digest of the complete canonical record, not to the fingerprint alone, which would stay the same if the severity changed.

## Consequences

- Matching the scope and the pin is a consistency check. It does not prove the source revision, the freshness of a run, the authenticity of a publisher, the coverage of a scan or the integrity of the evidence.
- The caller authenticates the policy and the configuration and binds the scope to the intended run, source and policy. The scope is derived by the evidence contract ([ADR-018](ADR-018-security-evidence-integrity.md)) and the orchestrator generates a new run identifier for every run, but the caller still declares the revision and the state of the source: Devkit neither inspects Git nor hashes the source tree.
- Malformed input never produces a passing result. The orchestrator records an exception raised by an adapter as the status `error`, which blocks, and a document or an option that is not valid ends the command with exit code 2.
- The policy is loaded from raw JSON by `Security\TrustedPolicyLoader`: it checks the SHA-256 of the bytes and then requires them to equal the canonical encoding, which rejects a duplicate key and any other variation. The JSON Schema of the policy describes decoded data only.
- The engine decides the result of `security:sca` (with the fixed threshold `info`), `security:scan`, `security:image` and `security:dast` (all unreleased): exit code 0 when the policy passes, 1 when every control completed and a finding blocks, 2 when a control is missing or did not complete. `security:release` and `assure --verify` (unreleased) evaluate the policy again when they verify evidence.
- A project cannot waive a single known finding. The gate opens only when the finding is fixed or when the owner changes the configuration or the policy, and a higher threshold applies to every finding of that severity.

## References

- [SPEC-010](../spec/SPEC-010-security-policy-engine.md): the rules of evaluation, the diagnostic codes and the acceptance cases.
- [JSON Schema of the policy](../schema/security-policy-1.0.schema.json): the structure of the decoded policy.
- [Unified security scan](../security/SECURITY-SCAN.md): the owner documents, the result of a scan and its exit codes.
