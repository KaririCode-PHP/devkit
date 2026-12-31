# ADR-051: Count branches in parts that PHP compiles alike

**Status:** Proposed (unreleased)

## Context

[ADR-049](ADR-049-branch-coverage-of-launcher-processes.md) collects the branches of a test run and of the launchers
it starts. Xdebug numbers a branch by its first opcode, and php-code-coverage joins processes by those numbers. PHP
gives the same source other opcodes when a class it uses is loaded already: `Decoded::string($policy['x'])` takes one
opcode more when `Decoded` is not loaded. Loading `src/` in three orders gave 242 functions of 127 files more than one
list of branches. A join then holds 12,732 branches where the source has 11,662, and can give the hits of one branch
to another. 87.47% came from such a join and says nothing in either direction.

A full run was also interrupted before it ended, and left no result. Xdebug keeps an entry for each call it follows
until the process ends and searches all of them, so the time of one process grows with the square of its calls.

§19.5 of the specification asks for 90% of the domain and 80% overall, and does not say which code is the domain.
Over all of `src/` the first count gave 94.42%, which hid `src/Runner` at 86.92%.

## Decision

[`tests/branch-coverage.php`](../../tests/branch-coverage.php) counts the branches, and the job `Branch Coverage` of CI
runs it.

- Every process runs with `opcache.enable_cli=1` and `opcache.optimization_level=0`, the launchers included. OPcache
  compiles a file without looking at the others. Its optimizer removes branches, so it is off.
- An inventory loads each file of `src/` once and lists its branches. It gives the total, so code that no test loads
  counts as not taken. A result with a branch that the inventory does not have is refused.
- Each test file is measured in a process of its own, and its result is written as soon as that process ends. A second
  run measures only what is missing or damaged. A result is used for the same tree, toolchain, PHP and test list only.
- The tests that ran must be the tests PHPUnit lists. A test file with a failure, a skip or a warning gets no result,
  and the count ends with 2 after it has measured the others.
- This repository takes all of `src/` as domain, so each directory of `src/` has to reach 90%, not only their average.
- CI keeps every result in the artifact `branch-coverage` for 90 days, also when the job fails. Another attempt of the
  same run starts from it. A run never takes the results of another run: a pull request could have written them.

## Consequences

The count is a lower bound for two reasons, and leaves nothing out because of them:

- Xdebug 3.4.5 and 3.5.3 do not report what a method takes when it runs through a first-class callable such as
  `self::isAllowed(...)`. One ordinary PHPUnit process over 162 test files took the 6,179 branches of the parts and 11
  more, all in such methods.
- PHP 8.4 compiles a call such as `implode(...)` in a namespace into two branches, one of them for a function
  `implode()` of that namespace. `src/` declares no function, so no test can take the 328 branches of this kind.

The count takes 9 minutes on two cores. Two tests that read 10,000 findings take half of the processor time, and more
cores do not shorten the longer one, which takes six minutes. The time comes from a table of Xdebug with 2,048 slots.
Built with 262,144, Xdebug 3.4.5 took that test file from 392 to 12 seconds and gave the same 238 results. CI uses the
published Xdebug.

PCOV stays the driver of the line floor. The classes of php-code-coverage that the count reads are internal, as in
ADR-022.
