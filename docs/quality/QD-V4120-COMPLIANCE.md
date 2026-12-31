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

## What the level 1 declarations cover

Specification 4.12.0 §§3–4 define the runtime level of this PHP 8.4 CLI and stdio MCP server.
The examples below are bounded observations. The experimental assessment engine cannot certify itself.

| Principle | Code and executable evidence | Limit |
|---|---|---|
| P1 Immutable state | AdmissionDecision is readonly. AssessmentPipelineTest::repeatedAssessmentsKeepDecisionsAndRunHistoryLocalToEachCall retains the first decision across a replay, an empty batch and a fresh evaluation. | This checks the decision and its lists. It does not establish every PayloadState invariant. |
| P2 Synchronous composition | AssessmentPipeline::evaluate checks each observation before summarizing and deciding. AssessmentPipelineTest::batchRequiresEveryObligationAndAllowsIndependentRuns covers incomplete and complete batches. | The experimental pipeline runs synchronously. Equivalence with the ARFA processor algorithm needs a separate review. |
| P3 Adaptive control | The per-call evidence and replay counters belong to one evaluation. | No adaptive controller is claimed. P3 is recommended at Core. |
| P4 Protocol independence | AdmissionEvaluatorTest::incompleteAssessmentsNeverPass exercises the decision without a transport. McpProtocolTest::separatesProtocolErrorsFromToolErrors checks the adapter. | These tests cover separate boundaries. Full CLI and MCP equivalence remains unverified. |
| P5 Observability | ProcessExecutor measures elapsed time with hrtime and returns a ToolResult. ProcessExecutorTest::executeRecordsElapsedTime exercises the field. | A duration alone cannot establish complete signal coverage for each command. |

ARFA 1.3 §6.2 also names PayloadState, ProcessorPipeline and DPO obligations. A component-level review
must map the applicable invariants to the actual types before claiming those obligations. The presence
of identifiers in TrustedPolicyReader is evidence about the policy format only.

AssuranceReferencesTest checks the 20 claimed rows of the [ASVS map](../../SECURITY.md#asvs-50-map)
against public PHPUnit test methods and named CI steps. A class-only citation requires a test in that
class. A method citation must resolve in exactly one class, including when suites reuse a short class
name. The two documentary references cover authorization and remediation. This check cannot establish
the adequacy of a test, a CI result, a non-applicability decision or an independent G6 receipt.

## Additional checks for issue #123

SourceConformanceTest checks direct access to the globals array, direct calls to the assertion function and PHPStan or Psalm suppression directives. The fixtures distinguish those constructs from quoted text, method names and prose. These syntax checks do not decide indirect calls or semantic coupling. Composer validation includes the committed lock. The generated Psalm configuration is still tested separately from the mandatory level 1 analysis.

## Measured checkpoints, 2026-12-30

The version output still says 1.16.1. This is an integration build only. **Automated admission fails closed** until the missing evidence is supplied. PHP 8.4.27, PCOV 1.0.12, Composer 2.11.4. There is no approved exception to the thresholds.

| Check | Command | Criterion | Measured scope and result |
|---|---|---|---|
| Tests | `kcode test --coverage --fail-on-risky --fail-on-warning` | Zero failures, skips or warnings | 3,539 tests, 68,817 assertions passed at `852939e`, before explicit documentation JSON |
| Coverage | Same command, then `kcode test --path-coverage` with Xdebug | 80% overall and 90% domain for lines and branches | 98.89% overall lines at `852939e`. Branches unverified. Xdebug 3.4.5 and 3.5.3 stopped with exit 11 at DocumentationArchitectureTest. No exclusion. |
| Static analysis | `CI=true php bin/kcode analyse` | PHPStan max and Psalm 1, zero errors | Both passed on the CLI changes below |
| Style | `kcode cs:fix --check` | Zero changes | 995 files clean |
| Complexity | `kcode complexity src` | §13 budgets | 2,378 methods, zero accepted breaches. Devkit exceeds the advisory public method count. |
| Algorithmic cost | `kcode perf:audit` | No unaccepted findings | 691 files, zero findings or baseline entries |
| Instructions | `php tests/performance-proof.php` | Both CI partitions pass | Pending remote confirmation. No request-path baseline claimed for this CLI. |
| Conformance | `kcode test --testsuite=Conformance` | Zero failed rules | 30 tests and 51,954 assertions passed |
| Mutation | Full Mutation Campaign | Both MSI values at least 80% | Pending. Do not reuse #141 measurements for a changed tree. |
| Security | `composer security` and independent owner verification | All required controls and receipt pass | Incomplete. The isolated local Composer process could not resolve the advisory service. No owner receipt. |

The CLI rows after the coverage row describe the source of local integration tree `d253a3f9cb9f1252545bc5cf7fe6e88af7dcc584` before this record. Reproduce on the final commit using [the CI workflow](../../.github/workflows/ci.yml). The exact release must publish its receipt alongside its SBOM, with the executor version and digest, verifier version, independently announced SHA-256 of SHA256SUMS and any equivalent merge commit. The owner runs the verifier in Specification 4.12.0 with a clean checkout and the separately approved configuration and policy digests. No release is authorized by this record.

## Branch coverage follow-up (unreleased)

A clean local PHP 8.4.29 environment with the verified Debian Xdebug 3.4.5 package reproduced the
coverage crash in the unit documentation architecture test. Splitting the generator into method
and member iterators preserved its fixture output; the four architecture tests completed (47
assertions), with 61/61 branches in the architecture class. The separate launcher-only run
completed three tests (40 assertions) with 9/9 command branches, using the proposed collector
in [ADR-049](../adr/ADR-049-branch-coverage-of-launcher-processes.md). Full branch coverage and
final admission remain pending. The preceding hosted run (9845ece) passed 3,542 tests / 70,290
assertions, 98.91% lines, all six mutation shards (15,894 mutants, strict MSI 91.0092%, covered
MSI 91.9990%) and both performance proofs; these measurements belong to that revision only.
