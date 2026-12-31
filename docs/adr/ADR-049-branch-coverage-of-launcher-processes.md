# ADR-049: Measure launcher branches with Xdebug

**Status:** Proposed (unreleased)

## Context

ADR-022 measures launcher lines with PCOV. Specification 4.12.0 §19.5 also requires branch evidence.
PCOV has no branch instrumentation. Xdebug 3.4.5 could not instrument the original
`DocumentationArchitecture::targets()` generator without terminating the process.

## Decision

Keep the normal PCOV lane unchanged. When PHPUnit requests path coverage, select the branch-capable
Xdebug prepend, collect raw lines and function branches and paths, and append those records through
PHPUnit's existing coverage metadata filter. No source or test is excluded.

Split the documentation architecture generator by declaration member kind. Its result, order and
lazy iteration are unchanged. This removes the instrumenter's failure on the existing fixture.
Use a separate coverage run from the mutation campaign.

## Consequences

The path-coverage run needs Xdebug with coverage enabled. Its cost is higher than PCOV; the
existing fast line-coverage gate remains unchanged. A targeted successful run is not a full
branch-coverage verdict. Record the actual complete branch counts before admission.
The locked PHPUnit configuration registry is internal, like the coverage APIs in ADR-022,
and must be revalidated when the toolchain changes.
