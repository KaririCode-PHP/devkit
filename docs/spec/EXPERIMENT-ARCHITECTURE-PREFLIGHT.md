# Experimental architecture policy preflight

```sh
kcode evidence architecture-policy-check policy.json "$TRUSTED_POLICY_SHA256" catalog.json
```

The policy digest must be provisioned by an independent trusted orchestrator, not calculated from candidate-controlled policy at admission time. Exit 0 means policy preflight only; exit 2 means invalid or incomplete input. This command does not authenticate observations, establish applicability, prove architectural conformance, or authorize a release. Existing quality, security, performance and release admission gates remain mandatory. Full attested admission is not exposed by this command.
