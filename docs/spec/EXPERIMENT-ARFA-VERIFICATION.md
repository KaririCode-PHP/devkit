# Experimental architecture verification contract (P0.5)

Not normative; not wired into release admission. Depends on review of specification PR #43.

## Reuse before abstraction
ToolResult and Security/BoundedResult already represent process execution. ExecutableVerifier checks pinned executable identity, not architectural properties. EvidenceContext is security-specific; preserve its public contract. ReleaseAdmission composes controls and runs nothing. Reuse these patterns and execution primitives after dependency review. Do not add production interfaces to kariricode/contract until at least two adapters demonstrate a shared contract.

## Ports (conceptual, not PHP APIs)
- Catalog reader: pinned catalog bytes -> validated obligations; duplicate IDs or unknown schema fail.
- Applicability evaluator: trusted profile + component capability mapping -> required, excluded with justification, or unresolved.
- Planner: obligations + trusted verifier registry -> ordered verification tasks, explicit missing verifiers. Policy 0.2 binds each requirement to one registered verifier ID and its digest; registry membership alone does not authorize an observation.
- Runner: task + pinned execution context -> bounded process result and artifacts.
- Interpreter: process result + independently checked oracle -> observation, counterexample or unknown.
- Evidence validator: observation + trusted expected context + artifact bytes -> accepted or invalid evidence.
- Admission evaluator: complete applicable obligations + accepted evidence -> admitted, rejected or inconclusive. No execution.

## Semantic rules
Execution completion is not success. A zero exit code alone is not an observation. Observed means the specified predicate held in the tested cases; disproven requires a replayable counterexample to the exact predicate. Timeout/error yield unknown; unsupported is explicit. Formal proof is deliberately unsupported in schema 0.1, not inferred from tests. Admission is a separate policy decision; observed evidence may satisfy an obligation only if its policy permits that method and coverage. Missing evidence, unknown applicability, stale context, duplicate or conflicting observations block strict admission. An authenticated counterexample cannot be overridden by a passing sample. Within one assessment, repeated pairs of requirement ID and trusted run ID count as invalid evidence. Independently authenticated runs with different IDs may corroborate one requirement; one run may report multiple different requirements. The adapter verifies each observation separately before combining the batch. Compare JSON record members by name and strict value, not their serialized order; byte-level validation still applies to each attested file.

## Trust boundary
The candidate cannot choose its own required obligations, trusted verifier, oracle, or expected digest. Bind repository, revision, catalog, lock, verifier, environment and run identity. Verify artifact bytes against trusted digests; schema validation alone establishes no authenticity. Run untrusted code isolated, without secrets. Keep stdout/stderr out of admission decisions unless interpreted by a trusted parser; redact secrets from artifacts. Do not treat hashes supplied solely by the candidate as provenance.

## Verification (unreleased)

The native report evaluates a pinned plan. The [policy preflight](EXPERIMENT-ARCHITECTURE-PREFLIGHT.md)
checks only that plan. Neither is a release approval. The integration test uses a
stand-in at the external GitHub CLI boundary. It checks that invalid context or
changed bytes stop processing before the first invocation.

Run the focused suite after Devkit initialization on Linux.

```sh
php .kcode/vendor/bin/phpunit --no-coverage tests/Unit/Architecture tests/Integration/AttestedAdmissionReportTest.php
```

### Mutation review

The architecture experiment is measured separately from the repository-wide
coverage floor. For a focused run, use Infection 0.35.5 with PCOV and this
configuration in a temporary file named `.infection.local.json` at the repository root.

```json
{
  "source": {"directories": ["src/Architecture"]},
  "phpUnit": {"configDir": ".", "customPath": ".kcode/vendor/bin/phpunit"},
  "logs": {"text": ".kcode/build/architecture-mutants.txt"},
  "mutators": {"@default": true},
  "minMsi": 80,
  "minCoveredMsi": 80
}
```

```sh
infection --configuration=.infection.local.json --threads=4 --with-uncovered \
  --test-framework-extra-args="--filter='Architecture|AttestedAdmissionReportTest'" \
  --no-progress --no-interaction
```

With PHP 8.4.28, PCOV and PHPUnit 12.5.50, the focused run detected 434 of
441 mutants. All were covered. Both raw scores were 98.41% against the 80%
floors of Specification §19.4. The test double only models the GitHub CLI
response. A production attestation still requires independent verification.

Seven mutations remain equivalent for the supported shapes with unique JSON
keys. Review them again whenever the shapes or the consumers of the internal
maps change. They remain enabled and count against the raw score.

| Location | Mutation | Reason the public outcome is unchanged |
|---|---|---|
| AssessmentPipeline, ObservationIntegrity, TrustedPolicyEnforcement | Store false instead of true as the membership marker | The maps are private to each operation. Membership uses isset or key differences, both of which retain false values. |
| AssessmentPipeline | JSON depth 32 changed to 31 or 33 | Observation 0.1 admits only shallow records and a list of flat artifacts. Deeper documents fail the shape checks even if decoded. |
| TrustedPolicyLoader | JSON depth 16 changed to 15 or 17 | Policy 0.2 requires scalar fields and three flat maps with scalar values. Nesting near either decoder limit is invalid. |

Catalog metadata can have nested values. The catalog depth limit is therefore
tested on both sides of the boundary.

## Remaining integration work

Connect Configurator and DI adapters after policy review. Keep the existing
security and release gates independent of this experiment.
