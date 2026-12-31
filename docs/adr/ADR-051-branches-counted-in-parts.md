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

## Decision

[`tests/branch-coverage.php`](../../tests/branch-coverage.php) counts the branches.

- Every process runs with `opcache.enable_cli=1` and `opcache.optimization_level=0`, the launchers included. OPcache
  compiles a file without looking at the others. Its optimizer removes branches, so it is off.
- An inventory loads each file of `src/` once and lists its branches. It gives the total, so code that no test loads
  counts as not taken. A result with a branch that the inventory does not have is refused.
- Each test file is measured in a process of its own, and its result is written as soon as that process ends. A second
  run measures only what is missing or damaged. A result is used for the same tree, toolchain, PHP and test list only.
- The tests that ran must be the tests PHPUnit lists. A test file with a failure, a skip or a warning gets no result,
  and the count ends with 2 after it has measured the others.

Xdebug 3.4.5 and 3.5.3 do not report what a method takes when it runs through a first-class callable such as
`self::isAllowed(...)`. The count is therefore a lower bound, which is enough for a floor.

## Consequences

Two runs of the same tests give the same branches. One ordinary PHPUnit process over 162 test files took the 6,179
branches of the parts and 11 more, all in methods that run through first-class callables. The store has to be in a
directory that outlives the machine to survive its loss. `kcode test --coverage` with PCOV stays the line gate, and CI
does not run the count yet. The php-code-coverage classes it reads are internal, as in ADR-022.

The count takes 9 minutes on two cores. Two tests that read 10,000 findings take half of the processor time, and more
cores do not shorten the longer one, which takes six minutes.
