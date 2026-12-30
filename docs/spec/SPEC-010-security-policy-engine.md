# SPEC-010: Security policy engine

**Version:** 1.0
**Status:** Normative
**Date:** 2026-12-08 (revised 2026-12-10)

## 1. Purpose

This specification defines the security policy of KaririCode Devkit and the evaluation that turns provider reports into a decision: passed, or not passed with reasons. A missing, incomplete or inconsistent report never passes. It details requirement F-06 and the policy parts of F-09 and F-10 of [SPEC-005](SPEC-005-security-foundation.md).

## 2. Scope

Covers `SecurityPolicy`, `SecurityPolicyEngine`, `ProviderScanReport` and `ScanStatus` in `src/Security/` and the structural [JSON Schema](../schema/security-policy-1.0.schema.json) of the policy. They exist since 1.4.0.

The engine evaluates normalized reports that trusted adapters supply, not the raw output of a process. It contains no scanner and no parser of tool output.

## 3. Policy

A policy has exactly two keys: `schema_version`, which is `1.0`, and `minimum_blocking_severity`, which is `info`, `low`, `medium`, `high` or `critical`.

```json
{"minimum_blocking_severity":"high","schema_version":"1.0"}
```

`SecurityPolicyReader::read()` takes data that is already decoded and trusted. It is not a parser of raw JSON, and the order of the keys does not matter to it. `TrustedPolicyLoader::policy()` loads a policy document and requires exactly the bytes shown above for the chosen severity ([SPEC-014](SPEC-014-security-orchestration.md)).

There is no default threshold: the owner selects one. No exception and no override of the policy exists.

The required providers come from `SecurityConfiguration` ([SPEC-008](SPEC-008-security-configuration.md)). A provider that is configured and not required may be absent, but a report that is submitted for it has to pass like any other. A report with the status `not_applicable` blocks, whether its provider is required or not: no applicability rules exist.

## 4. Provider report

A `ProviderScanReport` holds `provider`, `version`, `sha256`, `scope`, `status` and `findings`. Its constructor takes the first four as one `ReportOrigin` (since 1.5.0; in 1.4.0 they were four arguments), then the status and the findings. The provider matches `[a-z][a-z0-9-]{0,63}`, and `findings` is a list of at most 10000 `SecurityFinding` objects ([SPEC-009](SPEC-009-security-finding.md)): the constructors of `ReportOrigin` and of the report raise `InvalidArgumentException` for anything else. The other three are values whose type holds the rule (since 1.16.1; before, the constructor of the report checked them): the version is a `ToolVersion`, which exists only for a text that matches `[A-Za-z0-9][A-Za-z0-9.+_-]{0,63}`, and `sha256` and `scope` are `Sha256` values, which exist only for 64 lowercase hexadecimal characters.

The status is an adapter-level value. It is not the exit code of a process and not a policy verdict:

| Status | Meaning |
|---|---|
| `complete` | The adapter asserts complete normalized output. A zero exit code alone is not enough. |
| `error` | The run or its normalization failed. |
| `timeout` | The provider exceeded its time limit. |
| `unavailable` | The executable was not admitted. |
| `skipped`, `inconclusive`, `not_applicable` | Part of the contract. The orchestrator of SPEC-014 never produces them, and each of them blocks. |

## 5. Requirements

| ID | Requirement | Acceptance |
|---|---|---|
| PE-01 | A policy has exactly the keys `minimum_blocking_severity` and `schema_version`, the version `1.0` and a threshold of `info`, `low`, `medium`, `high` or `critical`. | An invalid version, unknown fields and an invalid threshold. |
| PE-02 | Every required provider has exactly one report. A missing or duplicate report never passes implicitly. | Fixtures with no report and with a duplicate report. |
| PE-03 | Every submitted report belongs to a registered provider and matches its version, its digest and the expected scope. | Fixtures for a wrong pin, a wrong scope and an unknown provider. |
| PE-04 | Only the status `complete` is eligible. Every other status blocks. | Every case of `ScanStatus`. |
| PE-05 | The origin of a finding matches the provider, the version and the digest of its report. | Fixtures with a finding of another provider and with a finding of another pin. |
| PE-06 | A severity at or above the threshold blocks, the severity `unknown` always blocks, and the confidence cannot waive a finding. | The severity matrix, and a high finding with low confidence. |
| PE-07 | The reason codes are unique and sorted. A blocking finding is named by the digest of its exact canonical record, and no raw report text appears. | Fixtures for the input order and for a duplicate finding. |
| PE-08 | The metadata of a report is bounded, and its list of findings is immutable. | Invalid metadata, and isolation from references the caller keeps. |

## 6. Evaluation

```php
// illustrative: an excerpt, not a program
public function evaluate(SecurityConfiguration $configuration, SecurityPolicy $policy, string $scope, array $reports): PolicyDecision
```

The result is a `PolicyDecision` (since 1.16.1; an array before that). `passed` is `true` only when `reasons` is empty. Each reason is a `PolicyReason`, and evidence records its text:

| Reason | Cause |
|---|---|
| `missing:<id>` | A required provider has no report. |
| `duplicate:<id>` | More than one report names the provider. |
| `unregistered:<id>` | The report names a provider the configuration does not hold. |
| `pin_mismatch:<id>` | The version or the SHA-256 of the report differs from the configuration. |
| `scope_mismatch:<id>` | The scope of the report differs from the expected scope. |
| `incomplete:<id>:<status>` | The status of the report is not `complete`. |
| `finding_origin_mismatch:<id>` | A finding names another provider, version or SHA-256 than its report. |
| `blocking_finding:<id>:<sha256>` | A finding blocks under the policy. `<sha256>` is the SHA-256 of its canonical record. |

An evaluation takes at most 64 reports, and a report at most 10000 findings. The total resources of an evaluation are not bounded beyond these counts.

The expected scope is a SHA-256 token of 64 lowercase hexadecimal characters that the caller supplies. It is meant to identify one fresh run together with its target and its policy. Equality with it is not authentication. The pin of a report is a declaration that is checked for consistency, not independent provenance.

Invalid input to a constructor or to the evaluation raises an exception. A caller at the orchestration boundary has to turn that exception into a result that does not pass, and must never catch it and report success. The hash of a finding is a diagnostic identifier, not an authorized key for suppressing the finding.

## 7. Limits

- The loader of owner documents and the mapping of process outcomes to statuses are in SPEC-014, and the run identity bound to evidence is in [SPEC-011](SPEC-011-security-evidence.md). The commands that gate on the decision are described in [Unified security scan](../security/SECURITY-SCAN.md).
- Applicability rules, exceptions that an owner authorizes with an expiry date, and baselines are not implemented.
- The model alone does not guarantee that every issue is detected, that a report is fresh or that a scan completed.

## 8. Acceptance

```bash
php bin/kcode test --filter=SecurityPolicyEngineTest
php tests/security-regression.php
php tests/security-orchestrator.php
```

`SecurityPolicyEngineTest` holds the fixtures of PE-02 to PE-07, the unknown field and the invalid threshold of PE-01, and the reference isolation of PE-08. Three acceptance items have no fixture: a policy with an invalid `schema_version` (PE-01), a finding whose `provider_sha256` differs from its report (PE-05), and a report with invalid metadata (PE-08).

The draft of this specification recorded one local validation on PHP 8.4.24: syntax checks on the four production files and 65 explicit standalone checks against the configuration and finding implementations. Those standalone checks are not in the repository. PHPUnit, static analysis, the style check and the PHAR build run in the CI workflow. No check in the repository validates a policy document against the JSON Schema.

## 9. References

- [ADR-017](../adr/ADR-017-fail-closed-security-policy.md): the decision behind the fail-closed evaluation.
- [SPEC-005](SPEC-005-security-foundation.md): the requirements of the foundation and its limits.
- [Unified security scan](../security/SECURITY-SCAN.md): how an owner writes the policy file, and how the decision becomes an exit code.
