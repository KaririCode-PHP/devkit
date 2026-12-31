# ADR-040: First-party cognitive-complexity measurement

**Status:** Accepted — amended by [ADR-047](ADR-047-scripts-meet-the-gate.md): the PHPStan configuration of this repository loads the rule
**Date:** 2026-12-26

## Context

Specification §13.1 originally named the PHPStan cognitive-complexity rule
and set a ceiling of 15. Signed Specification 4.10.1 (E-099) clarifies the
1.3.0 numerical reference. The package `tomasvotruba/cognitive-complexity` is abandoned.
Its 1.2.0 and 1.3.0 implementations disagree on homogeneous Boolean runs,
mixed operators, match expressions and nested closures. In particular,
the suggested successor admitted a fixture scoring 16 in the reference.
Replacing the package without a differential check could weaken a gate.

## Decision

Bundle a first-party scorer using the PHP syntax tree already installed
for the toolchain. Measure methods and named functions in `kcode complexity`
using the cognitive ceiling from the verified Specification manifest.
Missing scorer, budget or matching numerical reference cannot pass. The existing PHPStan configurations
and dependency locks are unchanged by this candidate.

The candidate is compared with the actual 1.3.0 scorer, not an assumed
implementation of the SonarSource paper. An else or elseif inherits the
enclosing if depth without adding its own, explicit break and continue
operands count, anonymous-class bodies contribute to the enclosing
function, and recursive calls have no special increment in that reference.
The separate §13.1 nesting budget is not changed.

## Evidence and consequences

The initial differential measured 2,181 methods and functions in DevKit
and Serializer: every score matched the 1.3.0 reference. Regression fixtures
cover scores 14, 15 and 16, nested branches, Boolean operators, match,
catch, ternary, nested closures, explicit jumps, anonymous classes and
recursion. An integration fixture isolates cognitive score 16 while the
other hard method budgets still pass. A named function with excessive
complexity must also fail. The candidate does not accept a cognitive
baseline as a way to suppress a new finding.

The normative reference is now clarified by the independently reviewed
and signed Specification 4.10.1 release. Migration still requires admission. Before removing the abandoned dependency, establish that the
first-party check is mandatory in the affected quality workflows,
inventory any separately configured class or dependency-tree controls,
correct actual breaches, and verify candidate admission. No previous
version or consumer lock is changed in this slice. A passing local check
does not establish release admission.

### Independent legacy class constraint

The current six AI-related configurations also define a class budget of
1,000 and empty dependency-tree selectors, with analysis of both source
and tests (and Service Client's existing fixture exclusion). This class
budget is separate from the Specification's 1.3.0 method metric. A
substitution with a sum of 1.3.0 method scores decreased 11 of 414 legacy
class scores, so it is not an equivalent replacement.

A deterministic compatibility candidate preserves the 1.2.0 class sum
with a conservative initial previous depth of zero per method. The old
visitor retains previous depth across methods; resetting it can only
increase the first increment, never suppress an old violation. In the
measured 964-class corpus (six current AI-related candidates plus DevKit),
960 scores were identical to the actual 1.2.0 class analyzer and four
were higher, with no lower scores. The boundary fixtures distribute the
class score across individually compliant methods, including 999, 1,000
and 1,001. The first-party PHPStan extension now applies both controls throughout
the configured analysis paths. Nonempty dependency-tree selectors fail
closed: their existing independent check must be retained until an
independently verified replacement exists.

### Explicit migration of PHPStan configurations

The extension is distributed in the DevKit PHAR and generated through
the existing configuration lifecycle under `.kcode/cognitive/`. A
consumer can replace the abandoned package's extension include with
`.kcode/cognitive/extension.neon` after adopting the admitted DevKit
version. Keep the existing analysis paths, exclusions and configured
class and function budgets unchanged. The independent class guard and
reference method rule are non-ignorable; a method ceiling above 15
is rejected. An existing nonempty dependency-tree selector prevents
migration rather than silently removing that control.

Integration tests execute the real governed PHPStan invocation after
`kcode init --skip-install`, compare the six generated resource hashes
with the bundled files, and verify both the method boundary (14/15/16)
and the independent class boundary (999/1,000/1,001). They reject an
unsupported selector and an excessive method ceiling. No consumer
configuration or dependency is removed by this candidate.
