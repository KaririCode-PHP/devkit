# ADR-013: Bounded provider execution

**Status:** Accepted
**Date:** 2026-12-08

## Context

`Core\ProcessExecutor` serves the interactive commands and the quality tools of KaririCode Devkit. It inherits the environment of the caller, waits for a process without a time limit and, when it captures output, keeps all of it. A security provider needs something else: an explicit operational result, a bounded capture and an environment that the caller controls. Changing `ProcessExecutor` for every command could break existing consumers.

## Decision

A separate class, `Security\BoundedExecutor`, runs security providers that are trusted independently of the project. It has no dependency and supports a Linux host only.

- It executes an absolute executable with an argument vector, without an intermediate shell.
- The child process receives the environment that the caller supplies explicitly. Nothing is inherited implicitly from the environment of the caller.
- Standard input is closed, and standard output and standard error are drained concurrently.
- A monotonic deadline and one byte budget for both output streams bound the run.
- The result names an operational outcome: `completed`, `spawn_error`, `timeout`, `output_limit`, `io_error` or `cancelled`. Partial output is discarded for every outcome other than `completed`.
- The exit code of a completed run is preserved and is not interpreted as a finding or as an approval.

## Consequences

- The executor is an execution primitive. It is not a provider, it takes no policy decision and it is not a sandbox.
- `security:sca`, `security:scan`, `security:image`, `security:dast` and `security:release` (all unreleased) run their tools through it, after the admission step of [ADR-014](ADR-014-pinned-provider-admission.md). Every other command that starts a process still uses `ProcessExecutor`.
- An absolute path does not authenticate where an executable came from. The caller verifies the executable and chooses safe environment values.
- The output of a completed run remains untrusted and can contain secrets. It must not be logged or published before the adapter of the provider has parsed and redacted it.
- When a run does not complete, only the direct child is terminated. Its descendants are not contained, and the process tree is not cleaned up.
- Cancellation is cooperative: a caller can supply a function that the executor polls before it starts the process and while it collects output. No command supplies one.
- CPU and memory quotas at the level of the operating system, execution inside a container and other operating systems are not implemented. When such limits are required, the infrastructure around Devkit has to provide them. `security:sca`, `security:scan`, `security:image` and `security:dast` refuse the Devkit container mode and run on the host.
- Process creation and cleanup by the kernel can take a run past the requested deadline. No hard real-time guarantee and no bound on total resource use is claimed.

## References

- [SPEC-006](../spec/SPEC-006-bounded-provider-execution.md): the execution contract, its limits and its acceptance cases.
- [Unified security scan](../security/SECURITY-SCAN.md): how the scan commands run their tools.
- [Foundation scope record](../security/P0-CLOSURE.md): why isolation and quotas are left to external infrastructure.
