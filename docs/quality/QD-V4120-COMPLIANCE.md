# QD-V4120: Devkit integration candidate (unreleased)

This is a pending record under Specification 4.12.0. The measurements of [the previous candidate](QD-V4111-COMPLIANCE.md) do not transfer. See [ADR-048](../adr/ADR-048-cli-check-status.md).

| Gate | Disposition | Required evidence |
|---|---|---|
| G1 | Pending | Exact-tree CI, branch and line floors, all six mutation shards, both performance proofs and clean tool reports |
| G2 | Pending | Review CLI migration, examples, docblocks and generated reference |
| G3 | Pending | Independent review of the integrated diff |
| G4 | Declared | ARFA 1.3 level 1 and ASVS 5.0 level 1 in composer.json, checked by spec:check |
| G5 | Pending | Conformance suite plus semantic review of public primitives, expected outcomes, fail-closed paths and coupled APIs |
| G6 | Pending | Independent §24.7 receipt for the exact revision. A candidate self-scan and a PHAR provenance attestation cannot replace it. |

Issue #123 remains open. The leading-backslash corpus and ADR-043 range-query exception require a separate reviewed scanner change. The plain Composer audit cannot always distinguish a finding from transport failure by exit code alone. Use the pinned audit for admission. E-102 applies only to the closed Contract proof. Devkit still requires mutation.
