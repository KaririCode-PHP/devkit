# ADR-022: The coverage counts the launcher processes the tests start

**Status:** Accepted — amended by [ADR-046](ADR-046-committed-locks.md): PHPUnit comes from the committed lock
**Date:** 2026-12-10

## Context

The integration tests run the commands the way a user does: each starts `bin/kcode` as a child process
in a throw-away project and checks its exit code and its output. PHPUnit measures the coverage of its
own process only, so the lines those children ran counted as untested. On 2026-12-10 the tests covered
67% of the executable lines of `src/`, and `src/Command/` under 4%. Many classes of `src/Core/` that only
the commands reach, such as the knowledge export, counted 0% as well, although an integration test
declares each of them in `#[CoversClass]`. Without `src/Command/`, no amount of unit tests could take
the figure past 79%. ADR-021 kept mutation testing out of the gates for this reason.

Testing the commands in the process of PHPUnit instead was rejected. They write to `STDOUT` and `STDERR`
directly, run tools with the streams of the process, and read the working directory and the environment
of the process, so the integration tests would have to be written again, and would no longer show what
a user sees.

## Decision

The integration tests count the line coverage of the launcher processes they start, the way PHPUnit
counts that of the processes it isolates a test in.

- While PHPUnit collects coverage and PCOV is loaded, `KcodeTestCase` starts `php` with PCOV enabled for
  `src/` and with `tests/Integration/Support/coverage-prepend.php` prepended. The prepended file collects
  the line coverage of the process and writes it to a temporary file when the process shuts down. It
  prints nothing.
- `ChildCoverage` adds those lines to the coverage of the test that started the process, filtered by the
  code the test declares in `#[CoversClass]` and its other attributes, as PHPUnit filters the coverage of
  the test itself. A line that a test runs without declaring its class still counts as not covered.
- No public API of PHPUnit adds coverage to a run. `ChildCoverage` uses the classes PHPUnit itself uses
  for its isolated processes, which PHPUnit and php-code-coverage mark internal:
  `PHPUnit\Runner\CodeCoverage`, `PHPUnit\Metadata\Api\CodeCoverage` and `RawCodeCoverageData`. They
  are used in the test support code only; nothing in `src/` depends on them.
- CI fails when the line coverage of `src/` is under 95%: `tests/coverage-floor.php` reads the Clover
  report of the test run. The floor is below the 99.3% the tests reach, so a change may add a guard that
  no test reaches, and not a feature without its tests.

## Consequences

- The coverage of a command is the coverage of the tests that run it as a user does. The coverage report
  shows which integration test covered each line of a command. The same tests cover 92.9% of the lines
  of `src/` instead of 67%, and the tests added with this decision for the lines still not covered take
  it to 99.3%. The 51 lines left are guards no test reaches without a change to `src/`: a system call
  that fails, a file that changes between two reads, data that was already validated, a PHP without
  PCOV, or a host unlike the test host, such as one without Composer where the devkit looks first.
- A launcher that a test starts runs slightly slower while coverage is collected. Without PCOV, with
  Xdebug for instance, the children are not measured and the figure is lower than in CI.
- CI resolves the toolchain anew on each run. A PHPUnit release that changes one of the internal classes
  makes every integration test fail in `ChildCoverage` on the next run, and the coverage is never lost
  without notice. The fix belongs in `ChildCoverage` alone.
- A process that a command starts in turn, such as a control of `kcode assure` or a call of the MCP
  server, is not measured: the options that enable PCOV are not passed on. Its command is measured by the
  tests that start it directly.
- The figure ADR-021 gives for the coverage, and its reason for leaving mutation testing out of the
  gates, no longer hold. Mutation testing would still not reach the commands: a mutant is loaded only in
  the process of PHPUnit.

## Follow-up: mutation of launcher processes

The earlier mutation limitation is addressed in test support by forwarding the
generated Infection bootstrap already loaded by the test worker to the launcher
process it starts. An ordinary coverage run continues to use the PCOV prepend
instead. The production launcher and its configuration are unchanged.

The initial diagnostic campaign on `AgentSkillCommand` generated 13 mutants:
12 killed, one escaped, no errors or timeouts (92.31% MSI). A no-op campaign
against the same diagnostic scope left all 13 alive and correctly failed its
threshold. These observations do not certify the full-source campaign.

The full campaign is configured across `src/` with no source filter,
including uncovered outcomes and timeouts. CI integration remains pending. See [Mutation](../MUTATION.md)
for the command and evidence.

## References

- [ADR-021](ADR-021-devkit-gates-itself.md): the gates the devkit runs on itself.
- [CI workflow](../../.github/workflows/ci.yml): the test run and the coverage floor.
- [KcodeTestCase](../../tests/Integration/Support/KcodeTestCase.php) and
  [ChildCoverage](../../tests/Integration/Support/ChildCoverage.php): how a test starts the launcher and
  counts its coverage.
