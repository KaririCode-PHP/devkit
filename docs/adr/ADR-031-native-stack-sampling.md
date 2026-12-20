# ADR-031: Collect native PHP stacks through an Excimer provider

**Status:** Accepted
**Date:** 2026-12-20

## Context

Instruction gates report regressions for a fixed workload. An elapsed
time or instruction count does not identify which PHP frames were on the
stack when a sampling timer fired.

## Decision

Run a trusted PHP script from the current Composer project without a shell,
on the host PHP interpreter. Load a private probe that drives Excimer.
The timer uses wall time; each result is a count of sampled stack records
(not timer overruns or an instruction count). Retain 64 distinct stacks and
at most 24 frames per stack. Report discarded records and only export
sanitized class and function names, omitting arguments, paths and workload
output. The host command stops waiting after 30 seconds and reports an
incomplete result if the collector, workload or evidence is unavailable.
Report the workload file checksum and runtime/provider versions.

## Consequences

The native extension is optional for normal DevKit commands. The dedicated
CI installs it and checks native collection and its incomplete cases.
The command does not isolate untrusted PHP code, start background workers,
or infer HTTP request/span ownership. A profile is not a benchmark and
does not certify ARFA P5 or its overhead.

## Alternatives Considered

- Reimplement stack sampling in PHP: a polling loop cannot sample arbitrary
  running PHP frames and would not be equivalent to the native provider.
- Treat Valgrind output as continuous profiling: useful for instruction
  comparisons, but it answers a different question.

## References

- [Excimer 1.2.3](https://github.com/wikimedia/php-excimer/tree/1.2.3)
- ADR-027, Performance Engineering Architecture.
