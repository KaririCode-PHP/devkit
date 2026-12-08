# Supply-chain assurance

Current: Composer audit, CycloneDX 1.5 inventory from locks, SHA-256 PHAR checksum and release gating on CI/Code Quality. Existing checksum verifies bytes against a trusted expected digest, not publisher identity.

Proposed: audit runtime, development and toolchain locks separately; inventory graph edges with explicit unresolved relationships; license policy and VEX with substantiated applicability; pin tools, rules, advisory data and action revisions; least-privilege build/publish separation; sign PHAR and verify signer issuer/identity; attest exact source/build inputs and artifact digest; compare independent builds before claiming reproducibility. Evaluate SLSA requirements against independently verifiable evidence; no level claimed.

Release admission rejects missing required evidence, stale or mismatched revisions, modified artifacts, invalid signatures or unacceptable policy decisions. Post-publication verification uses downloaded bytes. Preserve offline verification where feasible and make trust roots explicit. See [SLSA](https://slsa.dev/) and [Sigstore](https://docs.sigstore.dev/).
