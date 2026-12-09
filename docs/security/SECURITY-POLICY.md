# Security policy and evidence

[Handbook](../README.md) · [Security architecture](SECURITY-ARCHITECTURE.md) · [Unified security scan](SECURITY-SCAN.md)

This document states the rules the security commands (unreleased) apply to
the owner configuration, to findings, to policy decisions and to evidence. The
specifications and JSON Schemas it links hold the exact contracts.

## Configuration

The owner configuration is declarative JSON, versioned by its schema, and
unknown keys are rejected ([SPEC-008](../spec/SPEC-008-security-configuration.md),
[schema](../schema/security-configuration-1.0.schema.json)). It names the
required providers and declares each provider with its pinned executable and
its scope. The commands read it from a path given on the command line and
admit it by its SHA-256, so an untrusted checkout cannot weaken it.
Configurations are not merged.

## Findings

A finding records the provider with its version and SHA-256, the rule, the
category, the subject and its line, the severity, the confidence, and the CWE,
CVE and CVSS when the provider reports them
([SPEC-009](../spec/SPEC-009-security-finding.md),
[schema](../schema/security-finding-1.0.schema.json)). Its fingerprint is
computed from the canonical record. An unknown severity stays unknown and no
CVSS is invented. Only identical canonical records are merged. A finding
stores no raw tool output, and provider-supplied strings are sanitized.

## Policy

The owner policy has one setting, `minimum_blocking_severity`
([SPEC-010](../spec/SPEC-010-security-policy-engine.md),
[schema](../schema/security-policy-1.0.schema.json)). The decision fails, with
one reason for each cause, when:

- a required provider is missing, declared twice or not registered;
- a report's pin or scope differs from the configuration;
- a report is not complete: an error, a timeout, an unavailable, skipped,
  inconclusive or not-applicable provider fails closed;
- a finding reaches the threshold, or has an unknown severity.

Confidence never waives a blocking finding. The policy has no exception,
waiver or applicability rule, and an operational error is never suppressed.
A provider's execution outcome (`completed`, `spawn_error`, `timeout`,
`output_limit`, `io_error`, `cancelled`) and its report status stay distinct
from the policy decision.

## Evidence

Canonical evidence ([SPEC-011](../spec/SPEC-011-security-evidence.md),
[schema](../schema/security-evidence-1.0.schema.json)) binds the normalized
reports and the policy decision to a context: the declared source revision,
its SHA-256 and dirty state, the run identity, and the SHA-256 of the owner
configuration and policy. Verification recomputes the decision and requires
the expected digest and context, obtained apart from the evidence. Valid
evidence of a failed scan is distinct from invalid evidence.

Digests are integrity checks, not authenticity. The caller supplies the source
context, and Devkit measures neither the source tree nor its freshness. A
secret finding keeps its rule and location only, never the matched value. The
provenance of a built artifact is established by its GitHub artifact
attestation, which
[release admission](SUPPLY-CHAIN.md#release-admission-kcode-securityrelease)
verifies; Devkit holds no key registry and no signing protocol.
