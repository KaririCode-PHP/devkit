# ADR-050: Bind the experimental ARFA minimum to the policy version

**Status:** Proposed (unreleased)

## Context

The preflight checks a policy whose digest an independent owner provides. The original
runtime profile predates the separate A1 and ERROR-COMPLETENESS entries in the experimental
catalog published with Specification 4.12.0. Reinterpreting old policy bytes would change
the result of replaying an approved plan. Using the old minimum for a new plan would miss
two obligations at every runtime level.

## Decision

Select the reviewed minimum by the exact specification value inside the pinned policy.
Keep schema 0.2 and ARFA 1.3. Retain the 4.8.1 minimum for that version alone. Add A1
and ERROR-COMPLETENESS to Core under 4.12.0 and inherit both at the higher levels.
Refuse unrecognized versions. Require catalog membership and a verifier binding for every
obligation. A component plan without experimentalLevel remains component-specific.

## Consequences

Migration requires review of the new catalog, bindings and policy digest. Never retry a
refused policy under the older version. A reader cannot choose the owner's policy pin.
ADR-042 classifies this command as experimental. The extra profile is additive and leaves
the release gate, declared assurance levels and existing pins unchanged.

The [preflight guide](../spec/EXPERIMENT-ARCHITECTURE-PREFLIGHT.md) records the source and
PHAR regression. Acceptance verifies a plan only. It cannot establish runtime behavior.
