# ADR-027: A performance rule needs a measurement that proves it

**Status:** Accepted — amended by [ADR-028](ADR-028-performance-rules-from-the-specification.md): the rules, the exponents of their proofs and the defaults of the gate come from the bundled specification
**Date:** 2026-12-11

## Context

The devkit checks style, types, tests, complexity and security, but not performance. The `kariricode/parser`
repository has the one method in the ecosystem that has held up: Valgrind's Cachegrind counts the
instructions of one steady pass, which is a run of a warm-up pass and two passes minus a run of a warm-up
pass and one. Each run has PCOV and Xdebug off. The baseline is reviewed, and a change ships only if its
effect is measured.

A proposed foundation, delivered as a patch on 6dbb837, added `kcode perf:audit` with 20 rules, `KC-PERF-001`
to `KC-PERF-038` with gaps. They were said to come from the parser's work, together with 20 rejected traps,
`ANTI-01` to `ANTI-20`. Neither series exists in the parser's files or its history. The rules came without
measurements, and the patch's specification announced commands it did not implement: `perf:bench`,
`perf:cachegrind`, `perf:jit-inspect`, `perf:pareto` and `api:bc`.

Measuring the rules settled what each was worth:

- **Instructions grow quadratically with the array for three forms, without OPcache, with OPcache and with the
  tracing JIT.** The forms are an `in_array` search of an array the same loop grows, an array rebuilt by
  `array_merge` on each iteration, and a queue drained by `array_shift`. Each doubling of the array
  multiplies their instructions by 2^1.93 to 2^1.99, and those of the recommended form by about 2^1.
- **A for condition that calls `count()` is linear.** It costs 25 to 27% more without the JIT and 2.9% more
  with it.
- **Mutating an element of an array passed by value is linear.** It copies the array once per call, about
  1.6 times the cost. With the cycle collector on, it first looked quadratic: the collector runs when its
  root buffer of 10,000 entries fills, which makes a count jump at sizes unrelated to the algorithm.
- **The other rules have no measurement.** Some of them only make sense inside the parser.

Measuring also showed a trap of the method. A loaded PCOV that is enabled turns the JIT off without an error.
An earlier JIT measurement, run with flags passed but PCOV still enabled, was in fact a measurement without
the JIT.

## Decision

- **A rule exists only with a proof.** Each rule of `kcode perf:audit` has two workloads under
  `tests/Fixtures/performance/<rule>/`, each holding the same variants:
  - `flagged.php`, the forms the rule reports;
  - `clean.php`, the forms its remedy recommends.

  `tests/performance-proof.php` checks that the scanner reports each flagged variant once and nothing that
  is clean. It then has Valgrind count the instructions of a steady pass of every variant at n, 2n and 4n,
  in each of the three modes. A doubling must multiply the flagged form by at least 2^1.8 and the clean
  form by at most 2^1.2, at both steps.

  PHP runs hermetic (`php -n` with OPcache loaded) and with the cycle collector off. CI runs the proof. A
  pattern without such a proof, such as a constant-factor cost, is not a rule.
- **Three rules, renumbered.** They replace the patch's twenty:
  - `KC-PERF-001`: `in_array` or `array_search` on an array the loop appends to;
  - `KC-PERF-002`: `$a = array_merge(..., $a, ...)` in a loop;
  - `KC-PERF-003`: `array_shift` of the array the condition of a `while` or `do` loop reads.

  A rule follows an array by its access path only, a variable or a property of `$this`, so a finding never
  rests on a guess about aliasing. Two loops of the devkit matched; both are fixed.
- **`kcode perf:cachegrind`, the parser's gate for any project.**
  - `devkit.php` declares the benchmarks. Each benchmark is a script that receives its number of passes
    first.
  - The command counts a steady pass of each benchmark in each mode, plain, opcache or jit, with
    `opcache` and `jit` by default.
  - It compares each count with the committed baseline under a tolerance of 1% by default:
    - a lane above the baseline by more than the tolerance fails (exit 1);
    - a lane the baseline lacks cannot be decided (exit 2);
    - so cannot an absolute count from another PHP version than the baseline's (exit 2).
  - A benchmark can name a reference measured in the same run. It is then compared by ratio, which a new PHP
    build moves far less than the counts themselves.
  - `--update-baseline` measures every configured mode and writes the file, which only a reviewed commit
    changes.
- **Every run proves its mode.**
  - The counter disables PCOV and Xdebug.
  - It prepends a probe that records, when the process ends, the PHP version, whether OPcache and the JIT
    were on, how many times the cycle collector ran, and whether an instrumenting extension was active.
  - A run whose record contradicts its mode is refused with exit 2.
  - The collector's runs are part of the evidence.
- **No runtime dependency.**
  - The scanner is a bundled script that reads nikic/php-parser from `.kcode/vendor`, never the project's
    autoloader.
  - The value objects of the patch remain: finding, finding set, policy, policy engine and evidence. They
    are cut down to fields that carry information, and validated as the rest of `src/` is.
  - `perf_audit` stays an MCP tool. `perf:cachegrind`, which runs for minutes, is not one.
  - In `kcode assure`, `performance` is a control a project opts in to.
- **Measurement and coverage run in different processes.** Coverage keeps PCOV on in its own run, so the
  two never share an engine.

## Consequences

- The audit reports fewer patterns than the patch did, and each report states a measured cost and a measured
  remedy. On the `src/` of the 51 other repositories of the ecosystem, 2,922 files, it reports 9 loops, each the
  exact form of its rule; among them is the microtask queue of the event loop, drained by `array_shift`.
- A new rule costs a pair of workloads and a passing proof. A rule whose proof stops passing, on a new PHP
  version for instance, fails CI instead of lingering.
- The proof needs Valgrind and takes about three minutes on four cores; it runs in its own CI job. PHPUnit
  tests use a stand-in for Valgrind and need none.
- Instruction counts belong to one PHP build. A project that compares absolute counts updates its baseline
  when CI's PHP changes, or compares against a reference.
- `rector.php` is now committed at the root, the generated configuration plus a skip of the proof workloads,
  which Rector would rewrite into other forms.

## References

- [SPEC-015](../spec/SPEC-015-performance-audit-and-evidence.md): the commands, the rules, the proof and the
  evidence.
- [ADR-002](ADR-002-zero-dependencies.md): no runtime dependency.
- [ADR-017](ADR-017-fail-closed-security-policy.md): fail-closed decisions, which the exit codes follow.
- [ADR-020](ADR-020-agent-integration.md): the commands an agent may run through MCP.
- [ADR-026](ADR-026-devkit-meets-the-specification-gate.md): the gates the devkit holds itself to.
