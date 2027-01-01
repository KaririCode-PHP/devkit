# QD-V4120-COMPLIANCE: kariricode/devkit

Quality record of version 2.1.0 against KaririCode Specification 4.12.0 (§29.4). [CI run 53092078632](https://github.com/KaririCode-PHP/devkit/actions/runs/53092078632)
measured it on 2027-01-01, on revision `13c329315`. The release commit after it changes the version constant, the
changelog and the documentation, and no other code. CI measures it again before the release. The record of 2.0.0 is
[in its tag](https://github.com/KaririCode-PHP/devkit/blob/v2.0.0/docs/quality/QD-V4120-COMPLIANCE.md).

**Standards:** Specification 4.12.0; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

| Gate (§29.3) | Result | Decided by |
|---|---|---|
| G1: all §29.1 checks pass | PASS | Each row [below](#gates-291) |
| G2: the content of the documents | PASS, with a limit | [A reviewer](#not-automated), for the texts that changed since 2.0.0. The record of 2.0.0 covers the command reference |
| G3: a manual review for P0 issues | PASS, with a limit | [A reviewer](#not-automated), who also wrote the change of the scanner rules, and so is not independent on it |
| G4: ARFA and ASVS levels declared | PASS | `kcode spec:check` |
| G5: no known antipattern (§18) | PASS for the rules that a test decides | The conformance suite. `src/` is that of 2.0.0, and the other rows of §18 had no reviewer after 1.16.1 |
| G6: the security gate (§24) ends `passed` | In the release | The receipt of the exact commit (§24.7), so its result cannot be in this file. A workflow of another repository makes it, and the GitHub release publishes it |

## Gates (§29.1)

| Check | Measured | Result |
|---|---|---|
| Unit tests | 3,559 tests, 70,850 assertions | Pass |
| Coverage, lines | 98.93% of `src/`, 10,384 of 10,496; the floor is 95% | Pass |
| Coverage, branches | 94.49% of `src/`, 11,019 of 11,662, and at least 91.56% in each directory; the floor is 90% | Pass |
| Mutation | MSI 91.03% and covered MSI 92.00% over all of `src/`: 15,899 mutants, 14,446 killed, 27 with a syntax error; the floor is 80% | Pass |
| Examples (§17.3) | 27 examples: 10 run and pass, 17 are illustrative | Pass |
| Static analysis, style, Rector, complexity, algorithmic cost, secrets, `spec:check`, `docs:lint`, both performance proofs, the self-scan and the PHAR | Every job of that run and of Code Quality passed | Pass |

Issue #123 is closed. 2.0.0 left the change of the scanner rules to a review of its own, and this version has it
([ADR-052](../adr/ADR-052-scanner-rules-read-the-backslash-and-the-digest.md)). The plain Composer audit cannot always
distinguish a finding from transport failure by exit code alone. Use the pinned audit for admission. E-102 applies only to
the closed Contract proof. Devkit still requires mutation.

## Not automated

A reviewer decided G2 and G3 on 2027-01-01, on revision `13c329315`. The reviewer is an AI agent (Claude) that also wrote
the change of the scanner rules, its tests and its texts. On them it is not independent, so each item below is a comparison
that a machine made. The maintainer approved the change of the rules
([ADR-052](../adr/ADR-052-scanner-rules-read-the-backslash-and-the-digest.md)).

- **What ships.** The published PHAR of 2.0.0 and the PHAR of this version hold the same 749 files. Two differ: the PHP rules
  of the scanner and the version constant. So what the
  [record of 2.0.0](https://github.com/KaririCode-PHP/devkit/blob/v2.0.0/docs/quality/QD-V4120-COMPLIANCE.md#not-automated)
  says of the commands, their exit codes and the command reference holds here, with its limits: its reviewer did not read
  each changed file of `src/`, and the rows of §18 that no test decides had no reviewer after 1.16.1.
- **The rules on real code.** Semgrep 1.188.0 and OpenGrep 2.2.0 ran the rules of both versions on 12,768 PHP files of DevKit,
  Authenticator and the dependencies of DevKit and Logging. No finding is lost, no scan has a new error or takes longer, and
  the two engines agree. Semgrep reports one call more, an `\unserialize()` that OpenGrep reported before.
- **The packages of the ecosystem.** In `src/` of 63 KaririCode packages, 5,148 files, both engines report nothing with the
  rules of 2.0.0 and nothing with these.
- **One scan from end to end.** With Semgrep, `kcode security:scan` of 2.0.0 passes a class that stores a password as
  `\md5($password)`. This version ends with 1 and names the line.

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

## Branch coverage follow-up

A clean local PHP 8.4.29 environment with the verified Debian Xdebug 3.4.5 package reproduced the
coverage crash in the unit documentation architecture test. Splitting the generator into method
and member iterators preserved its fixture output; the four architecture tests completed (47
assertions), with 61/61 branches in the architecture class. The separate launcher-only run
completed three tests (40 assertions) with 9/9 command branches, using the proposed collector
in [ADR-049](../adr/ADR-049-branch-coverage-of-launcher-processes.md). Full branch coverage and
final admission remain pending. The preceding hosted run (9845ece) passed 3,542 tests / 70,290
assertions, 98.91% lines, all six mutation shards (15,894 mutants, strict MSI 91.0092%, covered
MSI 91.9990%) and both performance proofs; these measurements belong to that revision only.

## Branch coverage of the complete source, 2026-12-31

Measured with [`tests/branch-coverage.php`](../../tests/branch-coverage.php) ([ADR-051](../adr/ADR-051-branches-counted-in-parts.md)),
Xdebug 3.4.5 and php-code-coverage 12.5.12. Every test ran; none failed, was skipped or gave a warning.

| Source and tests of | Where | Tests | Branches of `src/` taken |
|---|---|---|---|
| `324b85172` | Local, PHP 8.4.27 on arm64 | 3,549 | **94.42%**, 11,011 of 11,662 |
| `26285fa09` | [CI run 53036679958](https://github.com/KaririCode-PHP/devkit/actions/runs/53036679958), PHP 8.4.29 on x86-64 | 3,559 | **94.49%**, 11,019 of 11,662 |
| `13c329315`, for 2.1.0 | [CI run 53092078632](https://github.com/KaririCode-PHP/devkit/actions/runs/53092078632), PHP 8.4.29 on x86-64 | 3,559 | **94.49%**, 11,019 of 11,662 |

The second count has ten more tests, which take eight more branches of `src/Runner`. Between the three, `src/` changed only
in the version constant and in `@since` tags. Each directory of the third count has the numbers of the second.

### The floor of the domain

§19.5 asks for 90% of the domain and 80% overall, and does not say which code is the domain. This repository takes all
of `src/` as domain, as [QD-V4111](QD-V4111-COMPLIANCE.md) does, so each directory is held to 90%. The first average hid
one that was under it.

| Directory | `324b85172` | `26285fa09` | Taken | Not possible to take |
|---|---:|---:|---:|---:|
| `src/Architecture` | 98.03% | 98.03% | 348 of 355 | 0 |
| `src/Command` | 93.47% | 93.47% | 2,204 of 2,358 | 48 |
| `src/Configuration` | 92.04% | 92.04% | 185 of 201 | 13 |
| `src/Core` | 95.30% | 95.30% | 3,856 of 4,046 | 114 |
| `src/Documentation` | 91.56% | 91.56% | 564 of 616 | 19 |
| `src/Exception` | 94.00% | 94.00% | 329 of 350 | 3 |
| `src/Mcp` | 94.19% | 94.19% | 243 of 258 | 6 |
| `src/Performance` | 95.64% | 95.64% | 395 of 413 | 9 |
| `src/Runner` | 86.92% | 93.08% | 121 of 130 | 6 |
| `src/Security` | 94.62% | 94.62% | 2,674 of 2,826 | 101 |
| `src/ValueObject` | 91.74% | 91.74% | 100 of 109 | 9 |

### What the numbers leave open

Both counts are a lower bound, and leave nothing out for it.

- PHP 8.4 compiles a call such as `implode(...)` in a namespace into two branches, one of them for a function
  `implode()` of that namespace. `src/` declares no function, so no test can take these 328 branches. Of the other
  11,334 the tests take 97.22%.
- Xdebug does not report what a method takes when it runs through a first-class callable such as `self::isAllowed(...)`.
  Some of the 315 branches that remain are of this kind.

The earlier 87.47% joined reports that numbered the same branches differently, and does not count.

### Raw results

[`branch-coverage-324b85172.tar.xz`](evidence/branch-coverage-324b85172.tar.xz) holds the first count: for each test file
the tests that ran and the branches they took, and `report.json` with every branch that no test took. Its SHA-256 is
`c6323406a958c2714d9b1fa9d4af995ea76a24a4890d873341966966e46e72b5`. PerfProfileCommandTest was measured
a second time there, because Excimer 1.2.3 [aborted PHP](../TROUBLESHOOTING.md). The job `Branch Coverage` publishes the
same files for each revision as the artifact `branch-coverage`, kept for 90 days.

The branch floor of G1 is decided by that job on the exact revision. The other gates stay as the first table says.
