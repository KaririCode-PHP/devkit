# ADR-039: ASVS component minima and expected repository

**Status:** Proposed
**Date:** 2026-12-26

## Context

Specification §22 requires an ASVS minimum of L1 for every component and L2
for named components. The historic G4 declaration check verifies membership
in the ASVS levels but does not compare a declaration to the required floor.
The specification generator now exports these existing minima (Specification
PR #49). The tool must not maintain an independent list of floors.

## Decision

Read the minima from the verified bundled manifest. Reject malformed floors,
invalid component identifiers and inconsistent levels. Local feedback uses
the candidate's canonical Composer name. The expected repository option
allows an independent, owner-controlled workflow to bind that name to its
repository and reject a mismatch before relying on the floor. The option is
not an authenticator: the caller must provide the independent identity.
Keep the historical declaration-only local check for older manifests, but
a repository-bound check without machine-readable minima is incomplete.
A passing declaration check does not verify the ASVS controls themselves.

## Consequences

An admitted build must pin a signed specification containing the extracted
minima before an owner-bound check can pass. The caller must authenticate its
repository and preserve the command evidence with the exact candidate.
The tool does not elevate a component's declared level or approve a release.
