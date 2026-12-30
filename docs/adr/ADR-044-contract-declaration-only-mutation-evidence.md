# ADR-044: Independent declaration-only mutation evidence

**Status:** Proposed
**Date:** 2026-12-29

## Context

Specification 4.11.1 §19.4 E-102 narrowly permits mutation to be recorded as
not applicable for Contract 3.0.0 after independently verifying the exact
production and autoload scope. Infection's no-source diagnostic is not a
successful mutation result.

## Decision

Provide a host evidence operation that the independent reviewer runs from a
clean exact committed checkout. The reviewer supplies the externally obtained
candidate identity and the separately verified SHA-256 of an admitted PHAR.
The verifier independently reconstructs the Git export and production scope,
checks exact autoload and runtime dependencies, compares committed bytes,
parses all source, and directly reruns the admitted tools including Infection.
The evidence result binds the revision, tree, source digests, lock and
configuration digests, toolchain checksum and raw report digests.

The operation returns a technical `not_applicable` result only for the exact
scope of E-102, never a numerical MSI. It preserves the raw Infection exit
status and rejects executable lines, unknown AST forms, incomplete scope,
stale identity, dirty checkout, unexpected tool results and any mismatch.
The official gate is not rewritten by this operation. Its independent reviewer
records applicability in the quality record; admission and release remain
separate decisions. The operation does not certify its own signature or accept
a candidate-supplied assertion of trust.

## Consequences

The independent verifier is reusable across clean checkouts, not a collection
of repository-specific CI exceptions. The only authorized package/version is
Contract 3.0.0; every other package continues to use the normal full mutation
gate. The unmodified full mandatory campaign remains in force for DevKit.
