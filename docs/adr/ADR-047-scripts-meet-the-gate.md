# ADR-047: The bundled scripts meet the gate of the source

**Status:** Accepted
**Date:** 2026-12-30

## Context

§29.1 of the KaririCode Specification asks for Psalm at `errorLevel="1"` and for the cognitive complexity of each method
in the static analysis. Devkit held `src/` to both and its other PHP to less. [ADR-026](ADR-026-devkit-meets-the-specification-gate.md)
left the scripts of `resources/quality`, the PHAR builder and the launcher at `errorLevel` 3, because some of them
include files whose path is known at run time only. [ADR-040](ADR-040-first-party-cognitive-complexity.md) wrote the
PHPStan rule and left it out of the PHPStan configuration of this repository. The complexity budgets and
`kcode perf:audit` run on `src/` alone.

The quality record of 1.15.0 listed the first two as divergences. Measured on 2026-12-30, the scripts that judge the
code of a project had 62 findings at `errorLevel` 1 besides the includes named below, five breaches of a budget of §13
in four methods and functions, and two loops that `perf:audit` reports.

## Decision

- `psalm.xml.dist` covers `src/`, `resources/quality`, `bin/build-phar.php` and `bin/kcode` at `errorLevel="1"`,
  without a baseline.
- It suppresses one issue type, in three files: `UnresolvableInclude` in `bin/kcode`, `resources/quality/complexity.php`
  and `resources/quality/coverage-evidence.php`. They load the autoloader of a project or a file that the user names, and
  Psalm cannot follow an include whose path it does not know. §29.1 admits this for a documented limitation of the tool.
- `tests/Stubs/excimer.phpstub` declares to Psalm the part of Excimer that the probe of `kcode perf:profile` calls. The
  extension is optional, and Psalm does not know it.
- `phpstan.neon.dist` loads the rule of ADR-040 with the limit of 15 for each method and function.
- `tests/Conformance/BundledScriptsTest.php` runs `kcode complexity` on the scripts, and `kcode perf:audit` on the
  scripts, the builder and the launcher. The builder and the launcher have no method and no named function, so the
  complexity budgets have nothing to measure in them.
- A script that shares its process with the code of a project keeps its functions and classes in a namespace of its own.
  The probe of `kcode perf:profile` also leaves no variable to the workload.

## Consequences

- The quality record lists no file that is held to a weaker gate than `src/`.
- What the scripts print and write is what they printed and wrote in 1.16.0, except for the corrections that
  [CHANGELOG.md](../../CHANGELOG.md) names.
- CI still runs the Psalm configuration that `kcode init` generates, at `errorLevel` 3, on these files. The step finds
  nothing that the gate does not.

## Alternatives

- **An annotation at each include:** it spreads the exception over the code. The configuration names the three files in
  one place.
- **The scripts as classes of `src/`:** a script runs in a PHP process of its own, which can be in the container of the
  project, where the classes of Devkit are not installed.
