# PHP security research

This document holds the benchmark protocol proposed for the security detection of KaririCode Devkit
and, after it, the record of the [P4 semantic research](#p4--semantic-security-research).

Status: the protocol was written on 2026-12-08, before anything was measured, and it was applied in
part only. The measurements that exist are the
[observed detection](../security/SECURITY-REGRESSION.md#observed-detection) of each provider of the
unified scan on its labeled corpus, and the P4 record, on its own probes only. Both give figures per
detector, not per CWE, and without uncertainty intervals; the repository records no independent
review of the cases, no held-out set and no evaluation of PSAbench. The unified scan,
`kcode security:scan`, was released in 1.4.0.

## Benchmark protocol

Use independently reviewed labeled cases, including vulnerable/safe pairs with the same weakness and realistic framework patterns. Evaluate PSAbench only after reviewing corpus license and setup. Keep calibration and held-out fixtures separate; do not tune on the held-out set. Run only in isolated authorized fixtures; do not expose vulnerable services publicly.

Measure per CWE and per provider: TP, FP, FN, TN, precision TP/(TP+FP), recall TP/(TP+FN), F1, FPR FP/(FP+TN), unsupported and inconclusive cases, execution failures, wall time and peak RSS. Report undefined denominators as null. Report sample counts, uncertainty intervals, macro/micro averages and raw confusion matrices; never count unexecuted cases as TN. Pin PHP, tool, rule and dataset revisions and repeat identical runs. Define finding-to-case mapping before evaluation. Review disagreements independently.

The targets first proposed, precision 95% and recall 90% on a declared controlled corpus, to be
recalibrated after a baseline, were not adopted: the [roadmap](../security/SECURITY-ROADMAP.md) that
followed admits no arbitrary percentage target and no invented numerical guarantee, and the observed
precision and recall are recorded as a regression baseline. The targets were never measurements or
guarantees.

Parser research: the first plan was to map the existing abstract-state and reference-transfer
capabilities of KaririCode Parser before implementing CFG/DFG/call graph, source/sink/sanitizer
contracts, intraprocedural then interprocedural analysis, aliases, path and context sensitivity and
conservative unknowns, and to keep a parser provider experimental until differential testing showed
acceptable precision, recall and runtime. The roadmap bounded that plan to P4: one narrowly defined
gap, at most one analysis for it and a go/no-go decision. The decision is NO-GO: no parser provider
exists, and independent Devkit consumers do not need KaririCode Parser. The record follows.

## P4 — Semantic security research

Question of the [roadmap](../security/SECURITY-ROADMAP.md): does
[KaririCode Parser](https://github.com/KaririCode-PHP/parser) give a measurable detection advantage
over the tools Devkit already runs? This record follows the roadmap items P4.1 to P4.3. It is
research: nothing in it is a Devkit feature, Devkit does not depend on the Parser, and the numbers
describe the probes named here and no other code.

### P4.1 — Baseline and gap

Measured on 2026-12-09 on Linux with PHP 8.4.21, Psalm 6.21.4 and Semgrep 1.188.0 with the eight PHP
rules Devkit ships, through `kcode security:scan --only=psalm-taint,semgrep` of revision
`e5481325eb63fdef8e7d3235eab066e31eaeecb6`, the first commit of pull request #40.

#### What the P1 corpus shows

In the [labeled corpus](../../tests/Fixtures/security-corpus/README.md) of the unified scan, four
vulnerable flows are missed by both detectors: a request body read from `php://input`, a value read back
from the database, an argument passed to a closure and the headers of `mail()`
([observed detection](../security/SECURITY-REGRESSION.md#observed-detection)). Three of them are a
source or a sink the tools do not know, which a stub, an annotation or a rule of those tools settles
without another analysis. The corpus holds no case about PHP references, names computed at run time or
single array elements, so it cannot show a gap in how PHP semantics are followed.

#### Probes

53 probes in [`tests/Fixtures/security-research`](../../tests/Fixtures/security-research/README.md)
cover the areas the roadmap names as candidates. Each one is a method that sends `$_GET['q']` to `echo`,
or keeps it away from `echo`, through one construct. Every label was confirmed by execution: the method
runs with a marker in the request, and the probe is vulnerable when the marker reaches the output
unescaped.

| Probe file | Construct | Vulnerable: reported | Vulnerable: missed | Safe: silent | Safe: reported |
|---|---|---|---|---|---|
| `ArrayShapes` | one element of an array | 4 | 0 | 4 | 0 |
| `ClosureCaptures` | value crossing a closure | 3 | 1 | 1 | 1 |
| `DynamicNames` | variable variables, dynamic property, `compact()` | 1 | 2 | 2 | 0 |
| `OutParameters` | by-reference parameter | 0 | 3 | 0 | 2 |
| `References` | reference between two local variables | 4 | 1 | 4 | 0 |
| `ForeachReferences` | `foreach` by reference | 1 | 5 | 3 | 1 |
| `ReferenceLimits` | local reference with another construct | 3 | 6 | 0 | 1 |
| All 53 | | 16 | 18 | 14 | 5 |

Every finding is Psalm's (42 findings, two rules on each of 21 lines): none of the eight Semgrep rules
is about HTML output, and Semgrep reports nothing. The scan took 4.6 s and 5.5 s in two runs, and its
largest process used 178 MiB. The label of each probe states what each detector reports.
`php tests/security-research-baseline.php --composer=<file> --psalm=<file> --semgrep=<file>` reproduces
the table and fails when a label no longer holds.

#### The gap

One gap is selected: **request data written, replaced or escaped through a reference between local
names inside one function body**, which is `$a = &$b` and the value variable of a `foreach` by
reference. On the 19 probes of `References` and `ForeachReferences` the baseline reports 5 of 11
vulnerable flows and 1 of 8 safe ones:

| Probe | Truth | Baseline |
|---|---|---|
| `References::writeThroughConditionalAlias` | vulnerable | missed: the reference is bound on one of two branches |
| `ForeachReferences::elementsWrittenByReference` | vulnerable | missed |
| `ForeachReferences::elementsWrittenByReferenceWithAKey` | vulnerable | missed |
| `ForeachReferences::lastElementWrittenThroughTheLeftoverReference` | vulnerable | missed |
| `ForeachReferences::secondLoopWritesThroughTheLeftoverReference` | vulnerable | missed |
| `ForeachReferences::elementsEscapedOnOnePathOnly` | vulnerable | missed |
| `ForeachReferences::elementsReplacedByReference` | safe | reported: the replacement through the reference is not seen |

Psalm follows a write through `$a = &$b` on a straight path, and it does not follow what a `foreach` by
reference writes into its array.

The other candidates were set aside:

- **By-reference parameters** (3 missed, 2 false alarms) need knowledge of the called function. For a
  method of the project that is an analysis across functions, which P4 excludes; for a built-in function
  such as `preg_match()` it is a list of functions, which the existing tools take as stubs or rules.
- **Names computed at run time** (2 missed) depend on the value of a string, not on a capability the
  Parser offers for reuse.
- **Closures** (1 missed, 1 false alarm) cross a function boundary, and the miss is already a recorded
  blind spot of P1.
- **Array elements** show no miss.

#### Relevant Parser capability

Studied: `kariricode/parser` 4.14.0 (commit `7ce2af819791fed0ba1e40edd6650e242af13c55`, 2026-12-07),
which needs PHP 8.4 and the packages `kariricode/contract` and `kariricode/exception`. Besides the
parser, its namespace `KaririCode\Parser\Semantic` holds an analysis engine. Three parts of it match
the gap:

- `ControlFlowBuilder`: the statement-level control-flow graph of a function body, in which a `foreach`
  has one edge for "another element" and one for "no element left".
- `DataFlowSolver`: a bounded forward fixed point over that graph for a domain the caller supplies
  (`Contract\DataFlowDomain`).
- `LocalAliasRelations`: which local names share a reference, definitely or possibly, intersected and
  united where paths join.

The engine is public and tagged `@experimental`: a minor release of the Parser may change it. It derives
type and heap facts and enables no diagnostic. It has no notion of request data, source, sink or
sanitizer: an experiment has to supply that domain itself, and that domain is the new analysis logic the
roadmap allows for P4.2 only.

#### Proposed improvement and fixed scope

Fixed on 2026-12-09, before any analysis code was written. "This revision" in this section is the
commit of pull request #40 that added it, `3c0189d0e6582f79274048677bee43f97be786b6`, which holds the
probes and no experiment. The pull request was squash-merged, so on `main` the section and the
experiment arrive together in `f7bbd32`.

**Experiment.** One check, `reference-flow`: inside one function or method body, follow request data
through local variables and local references to `echo` and `print`. It runs outside Devkit, from a
script that is given the autoloader of a Parser installation.

**Verdicts.** For every sink of a body:

| Verdict | Meaning |
|---|---|
| `not-applicable` | The body binds no reference: no `= &`, no `foreach` by reference, no by-reference array item or closure capture. The baseline tools cover it. |
| `unsupported` | The body binds a reference and holds a construct outside the model, or the sink receives a value the model cannot follow. No statement about the flow. |
| `reported` | A request value reaches the sink through modelled operations. |
| `none` | The body is modelled completely and no request value reaches the sink. |

**Modelled constructs.** A body is analysed when it holds nothing else:

- Statements: blocks, expression statements, `echo`, `if`, `while`, `do`, `for`, `foreach`, `switch`,
  `break`, `continue`, `return`, `throw`, `try`, `unset`.
- References: `$a = &$b` between plain local variables; `foreach ($array as &$value)`, with or without a
  key, where `$array` and `$value` are plain local variables. A name of a `= &` is not also the array or
  the value variable of a by-reference loop, the array of such a loop is not the value variable of
  another one, and such a loop does not run inside another one over the same array.
- Expressions: local variables, array elements, array literals, assignments, concatenation and
  interpolation, the other operators, casts, `?:`, `??`, `isset`, `empty`, `print`, literals, constants,
  property reads and calls. An array is one cell: its elements are not told apart.
- Sources: `$_GET`, `$_POST`, `$_COOKIE` and `$_REQUEST`. Sinks: the operands of `echo` and `print`.
- Functions: `htmlspecialchars()` and `htmlentities()` return a value free of request data; `trim()`,
  `ltrim()`, `rtrim()`, `strtolower()`, `strtoupper()`, `ucfirst()`, `nl2br()`, `sprintf()`, `implode()`,
  `substr()`, `str_repeat()` and `strval()` pass on what their arguments hold.

**What is not modelled is unknown, never clean.** Any other call, an object creation and a property
are not followed:

- A local variable given to a function, method or constructor that is not a built-in function may be
  taken by reference, and its value becomes unknown. For a built-in function PHP itself tells which
  parameters are by reference, and only a variable in such a position becomes unknown.
- Once a request value or an unknown value is given to such a call or stored in a property, a static
  property or a superglobal, every later property read and every later result of such a call is unknown.
- `$_SERVER`, `$_FILES`, `$_ENV` and `$_SESSION` are unknown.
- A sink that receives an unknown value and no request value has the verdict `unsupported`.

**Unsupported constructs.** One of them in a body that binds a reference makes every sink of the body
`unsupported`: a closure, an arrow function, a first-class callable, an anonymous class or a nested
function; `global` and `static` variables; a variable variable and `$GLOBALS`; `compact()`, `extract()`,
`get_defined_vars()`, `func_get_arg()` and `func_get_args()`; array destructuring; a reference to anything
but a plain local variable, a by-reference array item and a by-reference closure capture; `match`,
`yield`, `include`, `require`, `eval` and `exit`; a statement for which the Parser builds no graph, such
as `goto`; a file the Parser reports a syntax error for; and an analysis that exhausts a budget of the
Parser.

**Assumptions behind `none`.** Only the four superglobals are sources: parameters, properties and
constants hold no request data. Nothing is followed from one function to another. An unqualified call of
a name PHP defines as a built-in function, in a file that declares no function of that name, is that
function.

**Fixtures.** The 53 probes, unchanged from this revision on. The `reference-flow` part of each label is
the verdict expected from the model above: `reported` on the 11 vulnerable probes of the gap, `none` on 6
of its safe probes, `not-applicable` on 23 probes without a reference and `unsupported` on 12 probes
that combine a reference with a construct outside the model. One expected verdict is a known false
alarm: `ForeachReferences::onlyTheFirstElementIsWritten` is safe and expected as `reported`, because an
array is one cell.

**Expected benefit.** Six flows the baseline misses are reported, at the price of one new false alarm:
on the 53 probes, 22 of 34 vulnerable flows reported with the baseline instead of 16, and 6 of 19 safe
probes reported instead of 5.

**Comparison (P4.3).** Baseline and baseline with the experiment, on the same probes and machine:
reported and missed flows, false alarms, precision, recall, elapsed time and peak memory. In addition,
a survey of two trees of real code that Devkit consumers resemble, the 152 files of `src/` of this
revision and the 1,204 files of `src/` of Psalm 6.21.4: how many function bodies bind a reference, and
for how many of those the experiment is not `unsupported`.

**Decision rule.** GO needs all four; anything else is NO-GO:

1. *Conformance.* The experiment gives every probe the verdict of its label.
2. *Reach.* In each surveyed tree, more than half of the function bodies that bind a reference are
   analysed and not `unsupported`.
3. *Cost.* On the probes the experiment takes no longer than the baseline scan and no more memory than
   its largest process. The survey of each tree ends within 300 seconds, the longest run Devkit grants a
   provider, and within 128 MiB, the default memory limit of PHP.
4. *Maintenance.* The experiment uses only public Parser symbols, tagged `@api` or `@experimental`,
   needs no change to the Parser, and adds nothing to `composer.json` or `src/` of Devkit.

A GO would be a recommendation, not an integration: a provider that depends on the Parser needs the
approval of the maintainer and an analysis contract of the Parser that is no longer experimental. After
a NO-GO the experiment is removed or kept apart, and this record stays.

### P4.2 — Bounded experiment

The experiment is `tests/Research/ReferenceFlow`, four classes of 1,066 lines together, run by
`tests/security-research-experiment.php`. It was written after the scope above was committed, and no
label was changed afterwards.

| Class | Role |
|---|---|
| `BodyScope` | Reads the syntax of one body: whether it binds a reference, the first construct outside the model, its sinks and its loops by reference. It accepts listed node classes only, so syntax it does not know is unsupported. |
| `FlowState` | What is known at one point of the body: each local variable as clean, unknown or request data; the alias relations of the Parser; which variable refers to an element of which array; the elements a running loop has not reached. |
| `FlowDomain` | The domain given to the solver of the Parser: what each statement and expression of the model does to the state. |
| `ReferenceFlow` | For each named function and method body of a file: scope, graph, fixed point, and then the verdict of each sink. |

From the Parser it uses `PhpParser` and the syntax tree, tagged `@api`, and `ControlFlowBuilder`,
`ControlFlowGraph`, `DataFlowSolver`, `Contract\DataFlowDomain`, `Enum\FlowEdgeKind` and
`LocalAliasRelations`, tagged `@experimental`. No capability was missing, and the Parser was not
changed. What the Parser does not provide had to be written, and it is most of the code:

- The domain: which values hold request data and what an operator or a function does to them.
- Expressions. The graph of the Parser is made of statements, and an expression is opaque to it: the
  order of evaluation, the branches of `?:`, `??`, `&&` and `||`, and an assignment inside an expression
  are followed by the domain.
- The elements of an array under a loop by reference. `LocalAliasRelations` relates named variables, so
  "this variable refers to an element of that array" is kept beside it.

The Parser is given by path and is not a dependency of Devkit:

```bash
composer require kariricode/parser:4.14.0      # in an empty directory outside the project
php tests/security-research-experiment.php --parser=<that directory>/vendor/autoload.php
```

Measured with `kariricode/parser` 4.14.0, `kariricode/contract` 2.12.2 and `kariricode/exception` 2.0.4
on PHP 8.4.21, 2026-12-09. Every one of the 53 probes got the verdict of its label:

| Verdict | Probes | Of which |
|---|---|---|
| `reported` | 12 | 11 vulnerable, 6 of them missed by the baseline; 1 safe, the expected false alarm |
| `none` | 6 | 6 safe, one of them reported by the baseline |
| `unsupported` | 12 | 10 vulnerable and 2 safe: 9 by a construct outside the model (a closure in 3, a reference to an array element or a property in 2, a reference in an array, a loop over the value variable of another loop, a variable variable, a `static` variable) and 3 by an unknown value at the sink |
| `not-applicable` | 23 | 13 vulnerable and 10 safe, without a reference |

Failure is conservative. Checked once with generated files that are not kept: a file with a syntax
error, a body of 25,000 statements (over the 20,000 vertices of the graph builder), 300 nested loops
(over its 256 levels) and a loop around 19,000 statements (over the 100,000 steps of the solver) each
end as `unsupported`, the largest in under two seconds. With the test for a reference switched off in a
copy, the experiment went through all 4,230 function bodies of the two surveyed trees: 3,849 analysed,
381 unsupported by a construct, none failed and none exhausted a budget.

### P4.3 — Comparison and decision

Same probes, same machine, 2026-12-09. The baseline is the P4.1 measurement; "with the experiment"
counts a probe as reported when the baseline or the experiment reports it.

| On the 53 probes | Baseline | Experiment alone | Baseline with the experiment |
|---|---|---|---|
| Vulnerable, reported | 16 | 11 | 22 |
| Vulnerable, missed | 18 | 0 | 12 |
| Safe, reported | 5 | 1 | 6 |
| Safe, silent | 14 | 6 | 13 |
| No verdict | none | 35: 23 not applicable, 12 unsupported | none |
| Precision | 0.76 | 0.92 | 0.79 |
| Recall | 0.47 | 1.00 on the 11 vulnerable probes it gives a verdict for; 11 of all 34 | 0.65 |
| Elapsed time | 4.3 s to 5.5 s in five runs | 0.03 s to 0.04 s in six runs | the sum |
| Peak memory | 178 MiB to 179 MiB, largest process | 37 MiB to 38 MiB | the larger |

The six additional detections are the six missed probes of the [gap table](#the-gap). The additional
false alarm is `ForeachReferences::onlyTheFirstElementIsWritten`. The false alarm of the baseline on
`ForeachReferences::elementsReplacedByReference` remains: the experiment answers `none` there, and
adding a detector cannot withdraw what another one reports.

Survey of real code, `php tests/security-research-experiment.php --parser=<file> --survey=<directory>`:

| Tree | Files | Function bodies | Bind a reference | Analysed | Unsupported | `echo` or `print` in those bodies | Elapsed | Peak memory |
|---|---|---|---|---|---|---|---|---|
| `src/` of Devkit, revision `3c0189d` | 152 | 730 | 1 | 1 | 0 | 0 | 0.34 s | 39 MiB |
| `src/` of Psalm 6.21.4 | 1,204 | 3,500 | 38 | 14 | 24 | 0 | 3.73 s | 47 MiB |

The 24 unsupported bodies of Psalm: a loop by reference over a property or an array element in 10, a
closure in 4, array destructuring in 4, a reference to something other than a local variable in 3 and
an arrow function in 3.

**Decision rule.**

| Criterion | Result |
|---|---|
| 1. Conformance | Met: 53 of 53 verdicts as labeled. |
| 2. Reach | Not met: 14 of 38 bodies in Psalm (37%); 1 of 1 in Devkit. |
| 3. Cost | Met: faster and smaller than the baseline on the probes, and far inside the limits on both trees. |
| 4. Maintenance | Met as stated: public symbols only, no change to the Parser, nothing added to `composer.json` or `src/`. The price is 1,066 lines of analysis code for one check, on an interface a minor release of the Parser may change. |

**Decision: NO-GO.** The experiment is not promoted, and no provider is planned from it.

- The Parser is able to carry the analysis: its graph, solver and alias relations were enough for a
  check that reports all six missed flows of the gap, and its cost is negligible.
- The check does not reach the code it is aimed at. Criterion 2 fails, and the survey shows why the
  benefit would be small even if it did not: 39 of 4,230 function bodies bind a reference, and none of
  them holds an `echo` or a `print`. On these trees the experiment has nothing to report. A flow it
  adds needs its source, its reference and its sink in one function body.
- Reaching the bodies it refuses means following properties, array elements and calls. That is the
  general engine P4 excludes, and widening the model needs the approval of the maintainer.
- The gap is in how Psalm follows a `foreach` by reference. Psalm follows flows across functions, so a
  correction there covers what a check inside one function cannot. The probes of `ForeachReferences`
  are a reproducible case to report to its maintainers; reporting it is left to the maintainer.

What stays: this record, the probes and the baseline script. The experiment is kept apart and not
removed, so that the decision can be reproduced: no Devkit command, test suite or CI job loads
`tests/Research/ReferenceFlow`, it is not part of the PHAR, and Devkit declares no dependency for it.
It is bound to Parser 4.14.0 and is not maintained beyond that.

The decision can be revisited on new evidence: an analysis contract of the Parser that is no longer
experimental, a consumer whose code has the shape of the probes, or an approved wider model.

**Limits of this research.** The probes are few, synthetic and written by the author of the experiment;
they were not reviewed independently, which the protocol above asks for. Their labels are confirmed by
execution, their selection is not. No interval is given for any figure. The surveyed trees are a tool
and a library: page scripts and templates, where a request value, a reference and an output can meet in
one function, were not surveyed. Everything was measured on one machine.
