# Experimental architecture verification contract (P0.5)

Not normative; not wired into release admission. Depends on review of specification PR #43.

## Reuse before abstraction
ToolResult and Security/BoundedResult already represent process execution. ExecutableVerifier checks pinned executable identity, not architectural properties. EvidenceContext is security-specific; preserve its public contract. ReleaseAdmission composes controls and runs nothing. Reuse these patterns and execution primitives after dependency review. Do not add production interfaces to kariricode/contract until at least two adapters demonstrate a shared contract.

## Ports (conceptual, not PHP APIs)
- Catalog reader: pinned catalog bytes -> validated obligations; duplicate IDs or unknown schema fail.
- Applicability evaluator: trusted profile + component capability mapping -> required, excluded with justification, or unresolved.
- Planner: obligations + trusted verifier registry -> ordered verification tasks, explicit missing verifiers.
- Runner: task + pinned execution context -> bounded process result and artifacts.
- Interpreter: process result + independently checked oracle -> observation, counterexample or unknown.
- Evidence validator: observation + trusted expected context + artifact bytes -> accepted or invalid evidence.
- Admission evaluator: complete applicable obligations + accepted evidence -> admitted, rejected or inconclusive. No execution.

## Semantic rules
Execution completion is not success. A zero exit code alone is not an observation. Observed means the specified predicate held in the tested cases; disproven requires a replayable counterexample to the exact predicate. Timeout/error yield unknown; unsupported is explicit. Formal proof is deliberately unsupported in schema 0.1, not inferred from tests. Admission is a separate policy decision; observed evidence may satisfy an obligation only if its policy permits that method and coverage. Missing evidence, unknown applicability, stale context, duplicate or conflicting observations block strict admission. An authenticated counterexample cannot be overridden by a passing sample. Within one assessment, repeated pairs of requirement ID and trusted run ID count as invalid evidence. Independently authenticated runs with different IDs may corroborate one requirement; one run may report multiple different requirements. The adapter verifies each observation separately before combining the batch. Compare JSON record members by name and strict value, not their serialized order; byte-level validation still applies to each attested file.

## Trust boundary
The candidate cannot choose its own required obligations, trusted verifier, oracle, or expected digest. Bind repository, revision, catalog, lock, verifier, environment and run identity. Verify artifact bytes against trusted digests; schema validation alone establishes no authenticity. Run untrusted code isolated, without secrets. Keep stdout/stderr out of admission decisions unless interpreted by a trusted parser; redact secrets from artifacts. Do not treat hashes supplied solely by the candidate as provenance.

## Next implementation
Validate schema and cross-field constraints, add positive and adversarial fixtures, reject duplicate artifacts and wrong context, implement a pure admission evaluator only after policy review. Then connect Configurator and DI adapters. Preserve existing security and release gates. No CLI output or release changes in this experiment.
