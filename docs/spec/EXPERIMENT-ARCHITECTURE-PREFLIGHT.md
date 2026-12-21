# Experimental architecture policy preflight (unreleased)

```sh
kcode evidence architecture-policy-check policy.json "$TRUSTED_POLICY_SHA256" catalog.json
```

The policy digest must be provisioned by an independent trusted orchestrator, not calculated from candidate-controlled policy at admission time. Exit 0 means policy preflight only; exit 2 means invalid or incomplete input. This command does not authenticate observations, establish applicability, prove architectural conformance, or authorize a release. Existing quality, security, performance and release admission gates remain mandatory. Full attested admission is not exposed by this command.

Use local regular files. Stream wrappers are refused. The maximum sizes are 1 MiB
for the policy and 8 MiB for the catalog. Each required identifier must appear in
the pinned catalog, which must contain no duplicate requirement identifiers.

Policy schema 0.2 requires a `requirementVerifiers` object. Its keys must be
exactly the keys of `required`, and each value must name one ID registered in
`verifiers` with a pinned digest. For example, `"requirementVerifiers": {"I1": "state"}`
authorizes `state` only for `I1` unless another explicit binding names it.
A matching digest under a different verifier ID does not authorize that ID.
Regenerate and independently approve the policy digest when migrating;
legacy 0.1 policies with a global allowlist are rejected. Catalog and observation
schemas remain 0.1.

The separate native report uses exit 0 for admission, 1 for a verified
counterexample and 2 for an inconclusive result. Invalid entries count across
context, provenance and integrity checks. They prevent admission even in a
complete batch, while a verified counterexample still takes precedence.

## Experimental runtime plans

The trusted policy author can set the top-level integer `experimentalLevel`
to 1, 2 or 3. The loader then requires a cumulative minimum of 22, 34 or
43 IDs from [the draft catalog](https://github.com/KaririCode-PHP/specification/blob/e457f38aa42337ead0e8986332c1da1b1042feb9/arfa/experimental-requirements.json).
These counts include the Appendix D checklist. Keep both the catalog digest
and the policy digest under independent review. A false flag still requires
the obligation and prevents admission based solely on an observation.

Omitting the field retains component-specific policy checks. Never promote
a component result to a runtime level. The loader checks the ID set only.
A successful preflight supplies no evidence of execution or conformance.
