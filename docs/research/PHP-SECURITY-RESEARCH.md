# PHP security research protocol

Status: the protocol below is a proposal and holds no measurement. The record of the
[P4 semantic research](#p4--semantic-security-research) that follows it holds measurements on its own
probes only.

Use independently reviewed labeled cases, including vulnerable/safe pairs with the same weakness and realistic framework patterns. Evaluate PSAbench only after reviewing corpus license and setup. Keep calibration and held-out fixtures separate; do not tune on the held-out set. Run only in isolated authorized fixtures; do not expose vulnerable services publicly.

Measure per CWE and per provider: TP, FP, FN, TN, precision TP/(TP+FP), recall TP/(TP+FN), F1, FPR FP/(FP+TN), unsupported and inconclusive cases, execution failures, wall time and peak RSS. Report undefined denominators as null. Report sample counts, uncertainty intervals, macro/micro averages and raw confusion matrices; never count unexecuted cases as TN. Pin PHP, tool, rule and dataset revisions and repeat identical runs. Define finding-to-case mapping before evaluation. Review disagreements independently.

Initial aspirational targets: precision 95%, recall 90% on a declared controlled corpus; recalibrate after a baseline, and report per-CWE results. These are not current measurements or guarantees.

Parser research: map existing abstract-state and reference-transfer capabilities before implementing CFG/DFG/call graph, source/sink/sanitizer contracts, intraprocedural then interprocedural analysis, aliases, path and context sensitivity and conservative unknowns. Keep the parser provider experimental until differential testing demonstrates acceptable precision, recall and runtime. Do not require KaririCode Parser for independent DevKit consumers.

## P4 — Semantic security research

Question of the [roadmap](../security/SECURITY-ROADMAP.md): does
[KaririCode Parser](https://github.com/KaririCode-PHP/parser) give a measurable detection advantage
over the tools DevKit already runs? This record follows the roadmap items P4.1 to P4.3. It is
research: nothing in it is a DevKit feature, DevKit does not depend on the Parser, and the numbers
describe the probes named here and no other code.

### P4.1 — Baseline and gap

Measured on 2026-12-09 on Linux with PHP 8.4.21, Psalm 6.21.4 and Semgrep 1.188.0 with the eight PHP
rules DevKit ships, through `kcode security:scan --only=psalm-taint,semgrep` of revision
`e5481325eb63fdef8e7d3235eab066e31eaeecb6`.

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
largest process used 178 MiB. The label of each probe states what each detector reports, and
`php tests/security-research-baseline.php` reproduces the table and fails when a label no longer holds.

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

Fixed on 2026-12-09, before any analysis code was written; the revision that adds this section holds no
experiment.

**Experiment.** One check, `reference-flow`: inside one function or method body, follow request data
through local variables and local references to `echo` and `print`. It runs outside DevKit, from a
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
a survey of two trees of real code that DevKit consumers resemble, the 152 files of `src/` of this
revision and the 1,204 files of `src/` of Psalm 6.21.4: how many function bodies bind a reference, and
for how many of those the experiment is not `unsupported`.

**Decision rule.** GO needs all four; anything else is NO-GO:

1. *Conformance.* The experiment gives every probe the verdict of its label.
2. *Reach.* In each surveyed tree, more than half of the function bodies that bind a reference are
   analysed and not `unsupported`.
3. *Cost.* On the probes the experiment takes no longer than the baseline scan and no more memory than
   its largest process. The survey of each tree ends within 300 seconds, the longest run DevKit grants a
   provider, and within 128 MiB, the default memory limit of PHP.
4. *Maintenance.* The experiment uses only public Parser symbols, tagged `@api` or `@experimental`,
   needs no change to the Parser, and adds nothing to `composer.json` or `src/` of DevKit.

A GO would be a recommendation, not an integration: a provider that depends on the Parser needs the
approval of the maintainer and an analysis contract of the Parser that is no longer experimental. After
a NO-GO the experiment is removed or kept apart, and this record stays.
