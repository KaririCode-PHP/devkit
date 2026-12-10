# ADR-021: The devkit runs its own gates on itself

**Status:** Accepted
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
`kcode complexity` with a baseline, `kcode secret:scan`, `kcode docs:lint`, and the tests with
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
- **Complexity baseline.** `tools/complexity-baseline.json` records the 143 breaches that remained after
  the other changes of 2026-12-10, each as debt with the value measured that day, not as an accepted
  design. The baseline can only shrink: a new breach fails, and so does an entry that no longer breaches.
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
- The complexity debt stays: refactoring the methods in the baseline is separate work. The baseline keeps
  the number of breaches from growing, but it accepts a breach, not its value, so a method in it can grow
  more complex without failing the gate. Each entry records the value of 2026-12-10 for review.
- CI resolves the development dependencies anew as well, because Devkit commits no `composer.lock`. A
  php-code-coverage release that changes the internal data `kcode coverage:evidence` reads fails the
  test of the script on the next run.
- The four tools check a new script in `resources/quality/` through its directory. The suppression in
  `coverage-evidence.php` is no precedent: another one needs a decision of its own.
- Mutation testing is not a gate: with 42.5% line coverage of `src/`, a mutation score would mostly
  measure code that no test runs.

## References

- [CI workflow](../../.github/workflows/ci.yml): the steps that run the gates.
- [Shared quality checks and evidence](../EVIDENCE.md): what `kcode complexity`, `kcode secret:scan` and
  `kcode coverage:evidence` check.
- [ADR-009](ADR-009-root-config-precedence.md): when a root tool configuration wins over the generated
  one.
- [ADR-019](ADR-019-ci-security-hardening.md): the hardening of the CI and release workflows.
- [SPEC-012](../spec/SPEC-012-ci-security-hardening.md): the requirements of the CI, Code Quality and
  release workflows.
