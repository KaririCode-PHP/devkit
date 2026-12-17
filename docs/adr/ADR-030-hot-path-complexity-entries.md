# ADR-030: A complexity baseline entry kept for a hot path lives as long as its lane

**Status:** Accepted
**Date:** 2026-12-17

## Context

KaririCode Specification 4.8.0 adds §13.5 (E-079). A loop that a benchmark lane of §13.4 measures is a hot
path, and only there may code trade a norm for the speed the lane shows. A method may stay above a budget of
§13 when splitting it would add a call per item of a hot path. Its ADR names the lane, and its entry in the
complexity baseline (§13.2) gives the reason `hot-path:<lane>`: "the entry lives as long as the lane".

`kcode complexity` checked two things of a baseline entry: that the breach it accepts still exists, and that
its reason is not empty. It read no reason. An entry kept for a hot path could outlive the benchmark that
justified it, and stay as an ordinary entry that nothing measures.

The manifest of 4.8.0 does not carry the form of the reason; it is text of §13.5, as the forms of the
`KC-PERF` rules are text of §13.3. [ADR-028](ADR-028-performance-rules-from-the-specification.md) keeps what
kcode implements in code and takes from the manifest only the values it states.

## Decision

- `kcode complexity` hands its script, after the manifest, the lanes that `devkit.php` declares, named as
  `kcode perf:cachegrind` names them, `<benchmark>/<mode>`: each benchmark of `performance.benchmarks` in
  each mode of `performance.modes`, by default the specification's `opcache` and `jit`.
- A baseline entry whose reason begins with `hot-path:` is kept for a hot path. The text up to the first
  white space names its lane, and the rest is a note. The entry passes while `devkit.php` declares the lane,
  and fails when it names a lane `devkit.php` does not declare, or none. The summary counts the accepted
  entries that are on a hot path.
- The lane is checked against `devkit.php`, not against the committed instruction baseline: a declared lane
  that the baseline lacks is already undecided in `kcode perf:cachegrind`, which then does not pass.
- When the `performance` entry cannot be read, the lanes are unknown. An entry kept for a hot path then exits
  2 with the error `kcode perf:cachegrind` would report; a baseline without such an entry is checked as
  before.
- kcode does not read the ADR that §13.5 asks for. Review checks that it names the lane.

## Consequences

- An entry kept for a hot path goes with its lane: removing the benchmark, or the mode, fails the check until
  the entry goes too, or the method is split.
- The reason `hot-path:` becomes a contract of the complexity baseline: an entry whose reason begins with it
  for another purpose fails unless it names a declared lane.
- A project whose `performance` entry is invalid fails `kcode complexity` only when its baseline keeps an
  entry for a hot path.
- The complexity script takes the lanes as its second argument, and still refuses to run without kcode. No
  command, option or setting changes.

## References

- [ADR-024](ADR-024-specification-manifest.md): kcode reads the specification from its manifest.
- [ADR-028](ADR-028-performance-rules-from-the-specification.md): what kcode implements stays code.
- [SPEC-015](../spec/SPEC-015-performance-audit-and-evidence.md): the lanes of the instruction gate.
- KaririCode Specification 4.8.0, §13.2, §13.4 and §13.5; erratum E-079.
