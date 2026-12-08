# Supply-chain assurance

Current: Composer audit, CycloneDX 1.5 inventory from locks, SHA-256 PHAR checksum and release gating on CI/Code Quality. Existing checksum verifies bytes against a trusted expected digest, not publisher identity.

Proposed: audit runtime, development and toolchain locks separately; inventory graph edges with explicit unresolved relationships; license policy and VEX with substantiated applicability; pin tools, rules, advisory data and action revisions; least-privilege build/publish separation; sign PHAR and verify signer issuer/identity; attest exact source/build inputs and artifact digest; compare independent builds before claiming reproducibility. Evaluate SLSA requirements against independently verifiable evidence; no level claimed.

Release admission rejects missing required evidence, stale or mismatched revisions, modified artifacts, invalid signatures or unacceptable policy decisions. Post-publication verification uses downloaded bytes. Preserve offline verification where feasible and make trust roots explicit. See [SLSA](https://slsa.dev/) and [Sigstore](https://docs.sigstore.dev/).

An initial Linux host integrity gate checks a caller-trusted executable SHA-256 before bounded execution. It does not verify publisher identity, install packages, or secure the underlying directory against concurrent mutation. The proposed provisioning transaction is specified in [SPEC-007](../spec/SPEC-007-provider-admission.md).

Release hardening candidate: PHAR and release-note SHA-256 digests are exported by the candidate and checked by the publisher before publication, in addition to exact-main gate checks. This is same-workflow integrity, not signed provenance. See [SPEC-012](../spec/SPEC-012-ci-security-hardening.md).

Publisher-authenticated offline provisioning: [SPEC-019](../spec/SPEC-019-publisher-authentication.md) adds a DevKit-specific Ed25519 assertion before protected digest-addressed publication. This requires an independently trusted provider-to-publisher key mapping. It does not verify existing upstream signatures automatically, enforce the route for all executions, or provide key lifecycle/provenance guarantees.
