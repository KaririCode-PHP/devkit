# ADR-017: Fail-closed security policy evaluation

Status: Proposed; initial implementation candidate. Date: 2026-12-08.

## Decision

Use the existing owner-supplied SecurityConfiguration as the source of required providers and pins. Keep a separately versioned declarative severity threshold and an adapter-level scan report. A completed process is not a completed scan. Only a trusted adapter can attest that its output is complete and interpreted. Every required provider must supply exactly one registered report matching the expected scope and declared pin; every submitted report, including optional providers, must satisfy these rules. Optional providers may be absent. Unknown severity, all non-complete statuses (including not applicable), mismatched findings and duplicate reports block. Confidence does not lower severity. No suppression or exception interface is admitted in this initial slice.

Return a deterministic decision and sorted diagnostic codes, without raw scanner output. Bind finding reasons to the complete canonical record digest, not merely a fingerprint that could conceal changed severity.

## Boundaries

Scope and pin matching are consistency checks, not proof of source revision, run freshness, publisher authenticity, scan coverage or evidence integrity. Caller must authenticate policy and configuration and construct a fresh scope bound to the intended run, source and policy; future evidence integration must establish those properties. Malformed input exceptions must cause a non-passing gate in the future orchestrator. Policy schema describes already decoded data; duplicate-key-safe raw JSON loading remains pending. No CLI or real scanner is wired yet. See [SPEC-010](../spec/SPEC-010-security-policy-engine.md).
