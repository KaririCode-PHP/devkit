# Experimental architecture policy preflight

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
to 1, 2 or 3. The policy field `specification` selects one cumulative minimum.

| Specification | Core | Reactive | Full |
|---|---:|---:|---:|
| 4.8.1 | 22 | 34 | 43 |
| 4.12.0 (unreleased in Devkit) | 24 | 36 | 45 |

The [4.12.0 catalog](https://github.com/KaririCode-PHP/specification/blob/3e349ea8d94aa20e590ba69f4f289b2b1aea085d/arfa/experimental-requirements.json)
separately names `ARFA-1.3-A1` and `ARFA-1.3-ERROR-COMPLETENESS`. Include both
in the required map and bind each to a reviewed verifier when migrating a runtime plan.
The new policy bytes require a newly approved digest. There is no automatic fallback.

These counts include the Appendix D checklist. Keep both the catalog digest
and the policy digest under independent review. A false flag still requires
the obligation and prevents admission based solely on an observation.

Omitting the field retains component-specific policy checks. Never promote
a component result to a runtime level. The loader checks the ID set only.
A successful preflight supplies no evidence of execution or conformance.

## Reproduce the catalog check

With Python 3.10 or later and a sibling checkout of Specification v4.12.0, run
`php -d phar.readonly=0 bin/build-phar.php` followed by
`python3 tests/architecture-policy-catalog.py ../specification/arfa/experimental-requirements.json`.
The test pins the published catalog bytes. It derives the three complete plans from the
catalog levels and removes one obligation and its binding at a time. It runs 108 cases
per launcher. The fixture marks every observation insufficient for admission.
