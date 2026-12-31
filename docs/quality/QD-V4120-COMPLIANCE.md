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
| P4 Protocol independence | AdmissionEvaluatorTest::incompleteAssessmentsNeverPass exercises the decision without a transport. McpProtocolTest::separatesProtocolErrorsFromToolErrors checks the adapter. | The parity test below covers analyse. Other commands need their own evidence. |
| P5 Observability | ProcessExecutor measures elapsed time with hrtime and returns a ToolResult. ProcessExecutorTest::executeRecordsElapsedTime exercises the field. | A duration alone cannot establish complete signal coverage for each command. |

### Transport and timing evidence

SourceConformanceTest resolves PHP names in src/Architecture and src/ValueObject, including aliases
and references inside methods. A reference to Devkit Command or Mcp fails the test. Strings, dynamic
class loading and transitive dependencies remain outside this check.

McpCommandTest::analysisKeepsTheCliDecisionAndReportsTimePerCall compares the full analyse JSON
report with the MCP report on the same project. It runs the real launchers with local tool doubles.
It covers two successful tools and a failed PHPStan with Psalm absent. The test checks durations
and their sum independently for each invocation before comparing every other field. A skipped
tool has zero elapsed time and no exit code. The server can exit successfully after reporting a
failed tool. The caller must read the decision in structured content.

This is timing evidence only. Specification §3 P5 also calls for correlated traces, metrics, logs
and profiles. No claim about full signal coverage follows from two successful report comparisons.

### Core obligations still under review

| ARFA 1.3 obligation | Assessment boundary | Evidence still needed |
|---|---|---|
| I1 immutable state | The readonly decision retains its values across calls. | Establish the same property for each state transformation in scope. |
| I2 and I3 version and history | ObservationExecution identifies a run. A run identifier has no version or retention semantics. | Identify any versioned payload owner and exercise its retention policy or document the basis for exclusion. |
| I4 hash integrity | DeliveredObservation binds the delivered bytes. | This digest cannot establish a hash over payload data alone. |
| A2 and A3 composition and errors | AssessmentPipeline reduces independent observations. | A batch test cannot prove associativity of processor composition or preservation of history when appending errors. |
| DPO (§5.1 of the Specification) | RequestReader decodes a transport request. Tool validates arguments when constructing a command line. | Request can represent raw arguments and cannot serve as proof of an already validated input model. |

TrustedPolicyReader checks separate 4.8.1 and 4.12.0 profiles for experimental plans.
The [catalog regression](../spec/EXPERIMENT-ARCHITECTURE-PREFLIGHT.md) exercises each
omission on both launchers. Validating a list of obligations cannot prove the runtime
properties above or grant an exemption. See [ADR-050](../adr/ADR-050-experimental-arfa-catalog.md).

### ASVS reference coverage

AssuranceReferencesTest checks the 20 claimed rows of the [ASVS map](../../SECURITY.md#asvs-50-map)
against public PHPUnit test methods and named CI steps. A class-only citation requires a test in that
class. A method citation must resolve in exactly one class, including when suites reuse a short class
name. The two documentary references cover authorization and remediation.
The test also compares the 14 excluded requirement IDs and seven chapter IDs against the reviewed
inventory and requires a reason on every row. The inventory is local to this map. This check cannot establish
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

## Branch coverage of the complete source, 2026-12-31 (unreleased)

At revision `324b85172` the tests take **94.42%** of the branches of `src/`, 11,011 of 11,662. That is over the floor of 90%,
which holds for all of `src/`, taken as domain as in [QD-V4111](QD-V4111-COMPLIANCE.md). Without closures, which the report of
PHPUnit leaves out, it is 94.46%, 10,752 of 11,383. The commit after that revision adds this section and changes nothing else.

| Item | Value |
|---|---|
| Command | `php tests/branch-coverage.php --jobs=2` ([ADR-051](../adr/ADR-051-branches-counted-in-parts.md)) |
| Tests | 3,549 in 238 files, one process for each file; no failure, skip or warning. PerfProfileCommandTest was measured a second time, because Excimer 1.2.3 [aborted PHP](../TROUBLESHOOTING.md) |
| Environment | PHP 8.4.27, Xdebug 3.4.5, OPcache for the CLI with optimization level 0, php-code-coverage 12.5.12, Linux on arm64 |
| Not taken | 651 branches, 57 of them in methods that `src/` also uses as first-class callables |

The count is a lower bound, because Xdebug does not report what a method takes when it runs through a first-class
callable. TrustedPolicyReader, the case that showed the problem, has all of its 51 branches taken, the three of its
closures included. The earlier 87.47% joined reports that numbered the same branches differently, and does not count.

G1 stays pending: this is a local measurement, and CI does not run the count.
