# ADR-011: Evidence-driven security architecture

Status: Proposed. Date: 2026-12-08.

## Context

Existing Composer audit, heuristic secret scan and SBOM are useful but lack a unified trust, finding and policy model. The shared toolchain is not a sandbox.

## Decision

Extend the existing contracts incrementally with explicit trust context, bounded provider execution, normalized outcomes, consumer-owned declarative policy and revision-bound evidence. Preserve the zero-dependency core and independent adoption. Prefer optional adapters over reimplementing mature scanners. Keep semantic research experimental. Preserve legacy CLI semantics; do not conflate quality with security.

## Alternatives

Bundling every scanner increases supply-chain exposure and runtime requirements. A mandatory SaaS undermines independent operation. Building a native analyzer immediately lacks comparative evidence. Reject these as default architecture.

## Consequences

Provider admission needs pinned versions, license review, schema/error tests and measured performance. Strict trust enforcement and signed provenance remain future work. See [foundation spec](../spec/SPEC-005-security-foundation.md).
