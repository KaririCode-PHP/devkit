# ADR-045: The PHP types of kcode are internal

**Status:** Accepted
**Date:** 2026-12-30

## Context

§32.3 of the KaririCode Specification asks each public PHP type for one tier, `@api`, `@experimental` or
`@internal`, and §29.2 asks the conformance suite to check it.
[ADR-042](ADR-042-compatibility-promise.md) says that the promise of a version covers the command line and that no
guide asks anyone to call the classes. It left them without a tier, so §32.3 calls them candidates: published and
never promised. A reader of one class could not see that, and the rule of §29.2 had no answer in this repository.

## Decision

- Every type of `src/` carries `@internal`. Other packages do not use it, and a release changes it without notice.
- Every type of `src/` has a docblock whose first sentence says what the type is for.
- The conformance suite fails on a type without that sentence or with another number of tiers than one.

This replaces the last point of what ADR-042 leaves out: the types are no longer candidates. The rest of ADR-042
holds, with the same surfaces and the same promise.

## Consequences

- Psalm reports a use of these types outside the namespace `KaririCode`.
- The labelled paragraphs of §17.1 (C2 to C5) are the reference of a public type. Devkit has none, so its reference
  is the command line: `kcode <command> --help` and the guides.
- `kcode docs:coverage` leaves internal types out, so it measures no API here.
- One script outside this repository loads these types: `scripts/knowledge-bridge.php` of the documentation portal
  calls five services of `src/Core/` from the commit it pins, the one of 1.6.0. The pin keeps it working. Those
  services returned arrays until 1.16.0 and return typed results since 1.16.1, so the script changes when its pin
  moves: it passes each result to the encoder in `src/Documentation/` that writes the same document,
  `KnowledgeExportRecord`, `KnowledgeInspectionRecord`, `ProvenanceRecord`, `PortalContentRecord` or
  `FederationRecord`.
- An accepted ADR keeps the names it was written with. [ADR-028](ADR-028-performance-rules-from-the-specification.md)
  names `BenchmarkPlan::fromArray()`, which is `BenchmarkPlanReader::read()` since 1.16.1.
- A PHP API of Devkit, if one is ever wanted, starts with a decision that gives its types `@api`.

## Alternatives

- **Keep the types without a tier:** the rule of §29.2 stays unmet, and ADR-042 is the only place that says it.
- **`@api` for the types that other packages could use:** no package uses one, and the portal pins the commit it
  runs. A promise nobody needs would make each internal change a major release.
