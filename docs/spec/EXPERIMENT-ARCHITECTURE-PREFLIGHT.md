# Experimental architecture policy preflight (unreleased)

```sh
kcode evidence architecture-policy-check policy.json "$TRUSTED_POLICY_SHA256" catalog.json
```

The policy digest must be provisioned by an independent trusted orchestrator, not calculated from candidate-controlled policy at admission time. Exit 0 means policy preflight only; exit 2 means invalid or incomplete input. This command does not authenticate observations, establish applicability, prove architectural conformance, or authorize a release. Existing quality, security, performance and release admission gates remain mandatory. Full attested admission is not exposed by this command.

Use local regular files. Stream wrappers are refused. The maximum sizes are 1 MiB
for the policy and 8 MiB for the catalog. Each required identifier must appear in
the pinned catalog, which must contain no duplicate requirement identifiers.

The separate native report uses exit 0 for admission, 1 for a verified
counterexample and 2 for an inconclusive result. Invalid entries count across
context, provenance and integrity checks. They prevent admission even in a
complete batch, while a verified counterexample still takes precedence.
