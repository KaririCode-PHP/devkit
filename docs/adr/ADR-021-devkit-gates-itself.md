# ADR-021: The devkit runs its own gates on itself

**Status:** Accepted — amended by [ADR-022](ADR-022-coverage-of-launcher-processes.md): the coverage counts the launcher processes the tests start; amended by [ADR-026](ADR-026-devkit-meets-the-specification-gate.md): the configurations committed at the root replace the generated ones for `src/`, the scripts and the launcher, except Psalm for the scripts and the launcher, which [ADR-047](ADR-047-scripts-meet-the-gate.md) adds; amended by [ADR-046](ADR-046-committed-locks.md): both locks are committed, so CI no longer resolves the newest versions
**Date:** 2026-12-10

## Context

Up to 2026-12-10, the CI of KaririCode Devkit ran on itself the style check, static analysis, the tests
and an audit of its dependencies, and a separate job built the PHAR and ran the security commands with
the real scanners. It did not run `kcode rector`, `kcode complexity` or `kcode docs:lint`, which Devkit
offers to the projects that adopt it, and it ran `kcode secret:scan --self-test`, which checks the
scanner on a planted key, without scanning the repository. The generated configurations cover `src/`,
and for the style check and Rector `tests/`, so nothing checked the scripts that Devkit bundles in
`resources/quality/`, the launcher `bin/kcode` or the PHAR builder.

The first run of every command on Devkit itself, on 2026-12-10, found:

- `kcode rector` stopped before reading a file on the `kariricode` profile, because Rector had removed a
  set that the profile named.
- `kcode complexity` found 144 breaches of the complexity budgets.
- `kcode secret:scan` reported four findings, all false: test vectors that put a host and a port before
  an `@`, which it took for a user and a password.
- PHPStan level 9 found 6 errors and Psalm level 3 found 20 in the bundled scripts and the PHAR builder.
- A root `phpunit.xml` had diverged from the generated configuration. `kcode test` ignored it, because
  Devkit does not enable `root_configs` (ADR-009).

## Decision

CI runs on Devkit the gates it offers for the source and the documentation of a project, and the gate
list in `AGENTS.md` names the same commands: the style check, static analysis, `kcode rector`,
`kcode complexity` without a baseline, `kcode secret:scan`, `kcode docs:lint`, and the tests with
`--fail-on-risky` and `--fail-on-warning`.

- **Scripts and launcher.** PHPStan, Psalm, PHP-CS-Fixer and Rector check `resources/quality/`,
  `bin/build-phar.php` and `bin/kcode` with the generated configurations and explicit paths. These paths
  are not added to `source_dirs`, which also sets the coverage source of PHPUnit: the scripts run in a
  child process, where the tests cannot measure their coverage.
- **One suppression in coverage-evidence.php.** The script reads
  `CodeCoverage::getData()->lineCoverage()`, which php-code-coverage marks internal, and no public API of
  php-code-coverage gives the same data: the XML report leaves out the executable lines that no test
  covered, and the Clover and Cobertura reports leave out the methods of an enum. The call sits alone in
  the function `testsPerLine()`, which suppresses the `InternalMethod` issue of Psalm. `AGENTS.md` lists
  it with the `ForbiddenCode` suppressions of the `shell_exec` binary lookups, which `src/` already had,
  as code that does on purpose what Psalm forbids. Leaving the file out of Psalm was rejected: Psalm
  would then check none of the script. Its test has PHPUnit write a coverage report of a small project
  and checks the evidence the script derives from it; CI runs that test with pcov.
- **No complexity debt.** The 144 breaches are refactored in the same change: a method over a budget is
  split into steps, and a long parameter list is grouped into the values that travel together. The
  behavior is kept: a method without a test that pins its output gets one first, and most classes are
  also compared with their previous version on the same inputs, by the transcripts of their commands or
  by their return values on generated input. A baseline that recorded the breaches as debt was rejected: it would
  accept a breach without its value, so a method in it could grow more complex without failing the gate.
- **No check runs twice.** Code Quality keeps the checks that CI does not run: the validation of
  `composer.json`, the platform requirements and the audit of the project lock. It no longer repeats the
  style check and static analysis, which CI runs. Both workflows still gate a release (ADR-019), and their
  names are kept (SPEC-012).
- **One PHPUnit configuration.** The root `phpunit.xml` is removed, and `kcode test` keeps the generated
  configuration. That configuration is already strict about output during tests; CI adds
  `--fail-on-risky` and `--fail-on-warning`, which the root file set. The root file also disabled
  `@codeCoverageIgnore`, which nothing in `src/` uses.

## Consequences

- A change to Devkit meets the gates that a project adopting it meets. CI resolves the toolchain anew on
  each run, so a tool release that breaks a gate of the `kariricode` profile, as the removal of the
  Rector set did, fails here before a component reports it.
- A change that brings a method over a budget fails CI until the method is split. The budget of public
  methods per class stays a warning: `Devkit` and `ZapDastAdapter` exceed it.
- CI resolves the development dependencies anew as well, because Devkit commits no `composer.lock`. A
  php-code-coverage release that changes the internal data `kcode coverage:evidence` reads fails the
  test of the script on the next run.
- The four tools check a new script in `resources/quality/` through its directory. The suppression in
  `coverage-evidence.php` is no precedent: another one needs a decision of its own.
- Mutation testing is not a gate. The tests cover 67% of the lines of `src/`, and most of the rest is in
  `src/Command/`, which only the integration tests run: they start `kcode` as a child process, whose
  coverage is not measured and which loads no mutant. A mutation score would count every mutant of the
  commands as untested.

## References

- [CI workflow](../../.github/workflows/ci.yml): the steps that run the gates.
- [Shared quality checks and evidence](../EVIDENCE.md): what `kcode complexity`, `kcode secret:scan` and
  `kcode coverage:evidence` check.
- [ADR-009](ADR-009-root-config-precedence.md): when a root tool configuration wins over the generated
  one.
- [ADR-019](ADR-019-ci-security-hardening.md): the hardening of the CI and release workflows.
- [SPEC-012](../spec/SPEC-012-ci-security-hardening.md): the requirements of the CI, Code Quality and
  release workflows.
