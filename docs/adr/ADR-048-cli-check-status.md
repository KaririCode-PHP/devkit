# ADR-048: Separate check findings from operational failure

**Status:** Proposed (unreleased)

## Context

Specification 4.12.0 §26 reserves exit 1 for completed checks. ADR-042 protects documented statuses and JSON documents. The previous pinned Composer audit emitted evidence even without an output option.

## Decision

Use the existing tool report for `security --json` and `secret:scan --json`. Keep the canonical evidence format for `security:sca --json`. Print the policy outcome by default. Return 2 on invalid documentation input and unhandled command errors. Completed documentation checks with findings retain 1.

## Consequences

Migrate scripts that consume the default SCA output before upgrading. The default output change and the removal of Contract 2 compatibility justify a **2.0.0** candidate under ADR-042. A patch release cannot carry these changes. Leave the version constant and signed publication to the release procedure. A staged deprecation would preserve the old output but delay the requested CLI migration.
