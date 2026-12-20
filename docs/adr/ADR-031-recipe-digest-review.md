# ADR-031 — Verify recipe provenance separately from scanner decisions

**Status** Proposed (unreleased)

**Date** 2026-12-20

## Context

Gitleaks 8.30.1 reports some SHA-256 values in a recipe lock under its
`generic-api-key` rule. An API credential can also be a hexadecimal string.
The bytes of an application file can intentionally change after installation.
Its recipe lock still records the digest of the published template.

## Decision proposed for owner review

Add the offline rule `kariricode-recipe-sha256-v1` to the trusted review
process under Specification 4.8.1 §24.3. Bind the report and independently
obtained release facts to the same clean source. Compare the precise occurrence,
package, version, repository, reference, source-to-target mapping and template
bytes. Refuse ambiguous inputs and keep unexplained findings unresolved.

The [review contract](../security/SECURITY-SCAN.md#recipe-digest-review-unreleased)
records the decision boundary. Application code cannot enable the rule.
Trust starts with the external verifier, a read-only application snapshot,
and the authenticated inputs. A digest carried next to untrusted bytes is
insufficient.

## Consequences

Each original fingerprint remains available. Neither the policy engine nor
the reporter consumes the recommendations. Unknown severity still blocks.
The owner must review any proposed change to the detection rules separately
and retain the reason for each disposition. The review cannot authorize a
release or turn an incomplete scan into a successful one.
