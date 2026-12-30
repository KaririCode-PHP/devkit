# ADR-028: kcode takes its performance rules and the defaults of its gate from the specification

**Status:** Accepted
**Date:** 2026-12-11

## Context

[ADR-027](ADR-027-performance-engineering-architecture.md) made the following decisions of kcode, written
as constants of `tests/performance-proof.php`, `BenchmarkPlan` and `Workload`:

- the three `KC-PERF` rules;
- the exponents that prove them: at least 1.8 for the flagged form and at most 1.2 for the remedy;
- the defaults of `kcode perf:cachegrind`: OPcache and the JIT, a tolerance of 1% that a component may
  raise to 50%, and one warm-up pass.

KaririCode Specification 4.6.0 adopted them. §13.3 states the rules and their proof, §13.4 the instruction
gate, and the manifest carries both under `rules.performance` (errata E-067 to E-069). With a copy in kcode
and another in the specification, a component checked by kcode and one that follows the text could apply
different values, and nothing would show it.

[ADR-024](ADR-024-specification-manifest.md) bundles the manifest and reads from it what kcode applies, and
its tests read the bundled manifest instead of repeating its values.

## Decision

- `Specification` reads `rules.performance` into `SpecificationPerformance`:
  - the identifiers of the rules, in the order of the manifest;
  - the modes a proof counts in and its two exponents;
  - the modes the gate knows, its default modes, its default tolerance and the ceiling of the tolerance;
  - the warm-up of a steady pass;
  - the names of both commands and of both `devkit.php` settings.

  A manifest that lacks one of them is refused, as one that lacks any other rule kcode reads. So is a
  manifest whose remedy exponent is not below the flagged one, or whose default tolerance is above its
  ceiling.
- `kcode perf:cachegrind` takes from it the modes, the tolerance and the warm-up that a component leaves
  out, and the highest tolerance a component may set. `BenchmarkPlan` and `Workload` keep no default of
  their own.
- `tests/performance-proof.php` takes from it the rules it proves, the modes it counts in and the two
  exponents. It fails when its proofs name other rules than the manifest.
- What kcode implements stays code: the scanner and `PerformanceRule`, `RunMode` with its php options, the
  Valgrind command, the names of the commands and the settings of `devkit.php`. The PHPUnit tests compare
  each with the bundled manifest:
  - the rules, in order;
  - the modes;
  - `perf:audit` and `perf:cachegrind`;
  - `performance.audit_baseline` and `performance.benchmarks`;
  - the options of `instructionGate.counter`, which open the Valgrind command.

  kcode does not build a command line from the manifest at run time.

## Consequences

- No value changes: Specification 4.6.0 states the values kcode used.
- A new rule, mode or default reaches kcode only with the version of the specification that states it, in
  the change that bundles that version. A rule proved in kcode goes to the specification with its proof
  first: until a release of the specification lists it, kcode cannot ship it, because the test of the rules
  fails.
- A component that declares an older specification is measured with the values of the bundled one, and
  `kcode spec:check` warns that its declared version is older.
- `BenchmarkPlanReader::read()` (`BenchmarkPlan::fromArray()` until 1.16.0) takes the
  `SpecificationPerformance` as its third argument, and `Workload` requires its arguments and its warm-up.
  No command, option or setting changes.

## References

- [ADR-024](ADR-024-specification-manifest.md): kcode reads the specification from its manifest.
- [ADR-027](ADR-027-performance-engineering-architecture.md): the rules, their proofs and the gate.
- [SPEC-015](../spec/SPEC-015-performance-audit-and-evidence.md): the audit, the gate and the proofs.
- KaririCode Specification 4.6.0, §13.3, §13.4 and §29.1; errata E-067 to E-069.
