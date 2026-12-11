# SPEC-006: Bounded provider execution

**Version:** 1.0
**Status:** Normative
**Date:** 2026-12-08 (revised 2026-12-10)

## 1. Purpose

This specification defines how KaririCode Devkit runs the executable of a security provider as a direct child process with a time limit, an output limit, an explicit environment and optional cancellation. It details requirement F-07 of [SPEC-005](SPEC-005-security-foundation.md).

## 2. Scope

Covers `BoundedExecutor`, `BoundedResult`, `ExecutionBudget` and `ExecutionOutcome` in `src/Security/`. They exist since 1.4.0, except `ExecutionBudget` (since 1.5.0): in 1.4.0 `execute()` took the two budgets as two integers.

The executor serves a trusted launcher and runtime that start a provider the owner trusts independently, on a Linux host. It is not safe for arbitrary executable input. [SPEC-007](SPEC-007-provider-admission.md) admits the executable before this executor starts it, and [SPEC-014](SPEC-014-security-orchestration.md) turns the result into a provider report. The earlier commands, such as `kcode test` and `kcode security`, do not use it: they run tools through `ProcessExecutor` ([SPEC-003](SPEC-003-tool-runner.md)).

## 3. Interface

```php
// illustrative: an excerpt, not a program
public function __construct(private ?Closure $cancel = null)

public function execute(array $command, string $directory, array $environment, ExecutionBudget $budget): BoundedResult
```

`$command` is a non-empty list: the absolute path of the executable, then its arguments. `$environment` maps variable names to values. `ExecutionBudget` has two public properties: `timeoutMs`, the time limit, and `outputBytes`, the bytes that `stdout` and `stderr` may hold together. `BoundedResult` has four public properties: `outcome` (an `ExecutionOutcome`), `exitCode` (`?int`), `stdout` and `stderr`.

## 4. Requirements

| ID | Requirement | Acceptance |
|---|---|---|
| EX-01 | The executable and the working directory are absolute paths, the command reaches `proc_open()` as an array, so no shell interprets it, and both budgets are within their ranges. | Fixtures for a missing executable, an invalid budget and invalid paths. |
| EX-02 | The child receives exactly the environment the caller passes. Nothing is inherited. | A variable of the parent is absent in the child, and a supplied variable is present. |
| EX-03 | The deadline uses the monotonic clock, for a timeout of 1 to 300000 ms, and is still enforced after the child closes both output streams. | Fixtures with a sleeping child and with closed streams. |
| EX-04 | One budget of 1 to 16777216 bytes covers `stdout` and `stderr` together. | Overflow on each stream and on both combined; output of exactly the budget completes. |
| EX-05 | Both streams are read concurrently, without blocking. | Both streams hold the expected content. |
| EX-06 | A completed run keeps its exit code. Every other outcome has a `null` exit code and empty streams. | A non-zero completion, a timeout, an output overflow and a missing executable. |
| EX-07 | On every outcome other than `completed`, a direct child that is still reported as running is terminated, and the pipes are closed. Cancellation is cooperative. | Fixtures for a timeout and for the cancellation of a direct child. |
| EX-08 | No policy pass is inferred from the status of the process. | The orchestrator maps the outcome to a scan status and the policy engine decides (SPEC-014, [SPEC-010](SPEC-010-security-policy-engine.md)). |

## 5. Outcomes

| Outcome | Cause |
|---|---|
| `completed` | The child ended and both streams reached their end. The exit code and both streams are returned. |
| `spawn_error` | The executable is not a file or is not executable, or the process could not be started. |
| `timeout` | The deadline passed before the child completed. |
| `output_limit` | The child wrote more than the output budget. |
| `io_error` | A stream could not be switched to non-blocking mode, selected or read, or the child ended without an exit status. |
| `cancelled` | The cancellation closure returned `true`, before the start or during collection. |

An invalid invocation raises `InvalidArgumentException`: a budget outside its range (`Invalid execution budget.`), a host that is not Linux, an executable path that is not absolute, or a working directory that is not absolute or does not exist (`Bounded execution requires Linux and absolute paths.`). Any other exception is an operational failure for the caller: `SecurityOrchestrator` records it as the scan status `error` (SPEC-014).

The result is operational. It is not a normalized finding and not a security verdict.

## 6. Limits

- An environment that is not inherited does not isolate the child from the file system, the network, other processes or the resources of the operating system.
- There is no limit on total memory or CPU and no hard deadline: the deadline is checked between reads.
- The cancellation closure is optional. It has to be trusted and must not block. It is polled before the child is started and during collection, and a cancelled run returns no partial output.
- Descendant processes are not contained: only the direct child is killed. When containment of descendants or operating system quotas are required, the infrastructure that runs Devkit has to supply them.
- Docker is not supported, and the earlier commands are not integrated.

## 7. Acceptance

```bash
php bin/kcode test --filter=BoundedExecutorTest
php tests/security-regression.php
php tests/security-orchestrator.php
```

`BoundedExecutorTest` holds the fixtures of EX-01 to EX-06 and the timeout fixture of EX-07. `tests/security-orchestrator.php` holds the cancellation fixtures: before the start, during a running child, and the discarded output. Both scripts run the failing outcomes through the policy (EX-08), and the admission tests of SPEC-007 start the executor through `PinnedProviderExecutor`. The CI and Code Quality workflows add static analysis, the style check and the PHAR build.

No test passes a relative executable or a relative working directory (EX-01).

## 8. References

- [ADR-013](../adr/ADR-013-bounded-provider-execution.md): the decision behind bounded execution.
- [SPEC-005](SPEC-005-security-foundation.md): the requirements of the foundation and its limits.
- [Foundation scope record](../security/P0-CLOSURE.md): the approved scope of this trusted-host contract and what it excludes.
