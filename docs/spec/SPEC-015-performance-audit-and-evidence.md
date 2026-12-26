# SPEC-015: Performance audit, instruction gate and rule proofs

**Version:** 1.0
**Status:** Normative
**Date:** 2026-12-11 (revised 2026-12-17)

## 1. Purpose

This specification defines how KaririCode Devkit finds the loops whose cost grows with the square of their
data (`kcode perf:audit`), how it counts the instructions of a project's benchmarks against a reviewed
baseline (`kcode perf:cachegrind`), and how each rule of the audit is proved by measurement
([ADR-027](../adr/ADR-027-performance-engineering-architecture.md)).

The rules, the exponents that prove them and the defaults of the gate are those of §13.3 and §13.4 of the
KaririCode Specification. kcode reads them from `rules.performance` of the manifest it bundles
([ADR-028](../adr/ADR-028-performance-rules-from-the-specification.md)). Below, the fields of that entry
are named in code font, such as `proof.modes` or `quadraticAtLeast`, and the value beside each is the one
of Specification 4.8.1.

## 2. Scope

The specification covers the following:

- the scanner `resources/quality/perf-audit.php`;
- `PerfAuditCommand`, `PerfCachegrindCommand` and the classes of `src/Performance/`;
- the proof `tests/performance-proof.php` and its workloads under `tests/Fixtures/performance/`;
- the `performance` entry of `devkit.php`;
- the two JSON Schemas `performance-finding-1.0` and `performance-evidence-1.0`.

## 3. Rules

| Rule | Flags | Remedy the proof measures |
|---|---|---|
| `KC-PERF-001` | `in_array()` or `array_search()` on an array the same loop appends to, with `$a[] =` or `array_push()` | keep the seen values as keys and test them with `isset()` |
| `KC-PERF-002` | `$a = array_merge(..., $a, ...)` in a loop, in any argument position | collect the parts and merge them once: `array_merge(...$parts)` |
| `KC-PERF-003` | `array_shift($a)` in a `while` or `do` loop whose condition reads `$a` | read the queue through an index that moves forward, or use `SplQueue` |
| `KC-PERF-004` (since 1.9.0) | `array_unshift($a, ...)` on an array the loop keeps | append with `$a[] =` and call `array_reverse()` once after the loop |
| `KC-PERF-005` (since 1.9.0) | `in_array($k, array_keys($map))` in a loop | `isset($map[$k])`, or `array_key_exists($k, $map)` when a value may be `null` |
| `KC-PERF-006` (since 1.9.0) | `array_splice($a, 0, 1)` on an array the loop keeps | read the queue through an index that moves forward, or use `SplQueue` |
| `KC-PERF-007` (since 1.9.0) | `$a = [...$a, ...]` on an array the loop keeps, with `...$a` at any position | `$a[] = $x`, or collect the parts and spread them once |
| `KC-PERF-008` (since 1.9.0) | `$a = $a + [...]` on an array the loop keeps | `$a[$k] = $v` for a new key; test `array_key_exists()` first to keep an existing value, as the union does |

A loop's scope is its body and, for `while` and `do`, its condition. It does not include a closure, an arrow
function, a function or a class declared in it.

A rule names an array by its access path: a variable (`$queue`) or a property of `$this` (`$this->queue`).
An array reached any other way is not followed. A call reported for a nested loop and for the loop around it
is reported once.

A loop keeps an array that no statement of its body sets to a value that does not read it. A statement such
as `$seen = [];` starts the array again on each iteration, so a search cannot see what an earlier iteration
appended, and an array that holds one iteration's items does not grow with the loop. `KC-PERF-001` does not
report a search of an array the body sets that way, and `KC-PERF-004`, `KC-PERF-006`, `KC-PERF-007` and
`KC-PERF-008` report only an array the loop keeps. A loop nested in the body is a loop of its own.

A rule reads the arguments it names by position; a call that passes them by name is not followed. The
rules report the forms their proofs measure (§4), and no wider one:

- `KC-PERF-005` reports `in_array()` over `array_keys()`, not `array_search()`;
- `KC-PERF-006` reports `array_splice()` with the literal offset `0` and length `1`;
- `KC-PERF-008` reports the assignment `$a = $a + [...]`, whose right operand is an array literal. The
  compound `$a += [...]` adds to the array in place, at the cost of the new entries, and is not reported.

A finding holds the rule, the file relative to the project root, the line and the occurrence of the rule on
that line, with the scanner's version and SHA-256. It holds no excerpt of the source.

## 4. Proof of a rule

`tests/Fixtures/performance/<rule>/flagged.php` and `clean.php` hold the same named variants. Each is run as
`php <file> <passes> <n> <variant>` and runs its variant once per pass on `n` items. A variant whose form is
an operator returns what it builds, or its size: OPcache drops an operator whose result is never read, as it
drops the array union of `KC-PERF-008`, and the count would then measure a loop that does nothing
(Specification 4.8.1, E-094).

`tests/performance-proof.php` passes only when all of the following hold:

1. `perf-audit.php` reports each variant of `flagged.php` once under the rule, and nothing in `clean.php`.
2. Valgrind counts a steady pass (§5.2) of every variant of both workloads at `n`, `2n` and `4n`:
   - `n` is 1,000 for `flagged.php` and 8,000 for `clean.php`;
   - each count is taken in every mode of `proof.modes`: `plain`, `opcache` and `jit`;
   - PHP runs as `php -n` with OPcache loaded and `zend.enable_gc=0`.
3. At both doublings, `log2(count(2n) / count(n))` is at least `quadraticAtLeast` (1.8) for every flagged
   variant and at most `linearAtMost` (1.2) for every clean one.
4. `PerformanceRule`, the proofs and `algorithmicCost.rules` name the same rules, in the same order.

The parent proof process (unreleased) validates the scanner's complete single-file report and matches
every flagged finding to its independently reviewed source position and occurrence. Duplicate, missing
or relocated findings cannot stand in for a different variant. It checks scope, file count, parse errors,
and provider identity against the executed scanner. These internal checks do not authenticate the producer.

The parent proof process (unreleased) also checks each worker's exact ordered inventory of variants and
forms, the three prescribed sizes and three positive integer counts. Missing, extra or malformed
measurements make the proof incomplete (exit 2). It derives both growth exponents from those counts
without rounding before comparing the normative thresholds. The report retains the derived values.
The inventory and calculation checks do not authenticate the measurement producer.

The proof exits 0 when every rule is proved, 1 when a rule fails its proof and 2 when it cannot run, for
example without Linux, Valgrind or the toolchain, or when a run is refused (§5.3). `--report=<file>` writes
every count and exponent as JSON.

## 5. Instruction counting

### 5.1 Workload

A workload is a PHP script that receives the number of passes as its first argument, followed by its own
arguments, and repeats one unit of work once per pass.

### 5.2 Steady pass

A steady pass is the instruction count of a run with `warmup + 2` passes minus the count of a run with
`warmup + 1` passes. A benchmark that sets no `warmup` gets `steadyPass.warmup` (1); the allowed range
is 0 to 100.

Valgrind runs as `valgrind --tool=cachegrind --cache-sim=no --cachegrind-out-file=/dev/null`, and its
`I refs` line gives the count. The first two options are `instructionGate.counter`, which a test compares
with the command. A run fails with exit 2 in either of these cases:

- the run fails or does not produce exactly one positive integer `I refs` count under a single
  preceding Cachegrind header with the same process identifier (unreleased);
- the longer run does not cost more than the shorter one.

### 5.3 Modes and runtime record

| Mode | php options |
|---|---|
| `plain` | `opcache.enable_cli=0` |
| `opcache` | `opcache.enable_cli=1`, `opcache.jit=disable`, `opcache.jit_buffer_size=0`, `opcache.file_update_protection=0` |
| `jit` | `opcache.enable_cli=1`, `opcache.jit=tracing`, `opcache.jit_buffer_size=64M`, `opcache.file_update_protection=0` |

Since 1.9.2, with OPcache on, `opcache.file_update_protection=0` leaves no file out of the cache for being
new. By default OPcache compiles a file saved less than two seconds before the request started, counted
in whole seconds, without its optimizer and leaves it out of the cache. The probe is written just before
the first lane, so the first run of that lane sometimes compiled it that way and the second run never
did, and the steady pass of the lane counted the probe's optimization: about 8% of the lane
`cache-get/opcache` of KaririCode-PHP/cache ([#77](https://github.com/KaririCode-PHP/devkit/issues/77)).
The same applied to a file of the project saved just before a run.

Every run adds `pcov.enabled=0`, `xdebug.mode=off`, and `auto_prepend_file=` followed by the probe
`RuntimeRecord::PROBE`. It runs with `XDEBUG_MODE=off` in its environment as well, because Xdebug obeys
that variable over its ini setting. The probe and the record it writes lie in a new directory that only
the user can enter, so no other user can plant a record. When the process ends, the probe records the
following:

- the PHP version;
- whether OPcache and the JIT were on;
- the number of runs of the cycle collector;
- whether Xdebug or PCOV was instrumenting the run. For Xdebug this is its active modes, as
  `xdebug_info('mode')` reports them where that function exists.

A run is refused with exit 2 when any of these holds:

- it left no record, or an observed field is missing, mistyped or invalid (unreleased);
- it was instrumented;
- it reports the JIT on but OPcache off (unreleased);
- `plain` ran with OPcache;
- `opcache` ran without OPcache or with the JIT;
- `jit` ran without the JIT.

The two runs of a steady pass and all the lanes of a `perf:cachegrind` invocation must report the
same PHP version (unreleased). A conflicting measurement cannot update a baseline or pass a check.
These checks establish internal consistency, not producer authentication: a workload that runs with
the same user can still write its probe record or imitate tool diagnostics. A matching transcript and
PHP version do not establish a trusted execution receipt, identical PHP builds, or authorization to
reuse the result in another invocation.

## 6. Configuration

```php
<?php // devkit.php: every key of the performance entry
return [
    'performance' => [
        'disabled_rules' => ['KC-PERF-002'],
        'audit_baseline' => 'perf-audit-baseline.json',
        'benchmarks' => [
            'parse' => ['script' => 'benchmarks/parse.php', 'arguments' => ['corpus'], 'warmup' => 1],
            'parse-small' => ['script' => 'benchmarks/parse.php', 'arguments' => ['small'], 'reference' => 'parse'],
        ],
        'modes' => ['opcache', 'jit'],
        'tolerance' => 0.01,
        'instruction_baseline' => 'performance-baseline.json',
    ],
];
```

Any other key of the entry is refused with exit 2. The settings are checked as follows:

- `disabled_rules` holds known rule IDs only.
- A benchmark name matches `[a-z0-9][a-z0-9._-]{0,63}`.
- A benchmark's `script` resolves to a file inside the project root.
- A `reference` names another benchmark that has no reference of its own.
- `modes` is a non-empty list; its default is `defaultModes`: `opcache` and `jit`.
- `tolerance` is a number above 0 and at most `tolerance.max` (0.5); its default is `tolerance.default`
  (0.01).

## 7. Commands

### 7.1 `kcode perf:audit [<path>...] [--baseline=<file>] [--sarif=<file>] [--json]`

The command scans the given paths, by default the source directories, for `.php` files. It leaves out
links and the `.git`, `.kcode`, `vendor`, `build` and `node_modules` directories. It needs the toolchain
and changes no file of the project.

- A path outside the project root is refused with exit 2.
- A file whose path is not UTF-8 or holds a control character is not read. It counts as a file that
  does not parse, with its path escaped as JSON escapes it.

The audit baseline is a JSON object that maps a key `<rule>:<file>:<line>:<occurrence>` to a non-empty
reason. A key of another form is refused with exit 2. A finding whose key is in the baseline is
accepted.

An entry is stale when no finding matches it and the run judged its file, that is, the file lies under
a scanned path and parses. So a run limited to some paths leaves the entries of other files alone. A
finding of a disabled rule blocks nothing, and the entry that accepts it is not stale.

| Exit | Meaning |
|---:|---|
| 0 | no finding outside the baseline and no stale entry |
| 1 | a finding outside the baseline, or a stale entry |
| 2 | invalid options or configuration, an unreadable baseline, a file that does not parse, or a scanner failure |

`--sarif` writes SARIF 2.1.0 with the summary and the remedy of each rule. The partial fingerprint
`kcodePerformanceFinding/v1` is the SHA-256 of the baseline key.

### 7.2 `kcode perf:cachegrind [--mode=<modes>] [--json]` and `kcode perf:cachegrind --update-baseline`

The command measures every lane `<benchmark>/<mode>` (§5). `--mode` restricts the run to some of the
configured modes.

`--update-baseline` takes no other option. It measures every configured mode, writes the instruction
baseline and exits 0, so the baseline always comes from one run on one PHP build. Otherwise the command
compares each lane with the baseline:

- **The compared value.** It is the lane's count, or for a benchmark with a reference its count divided
  by the reference's count in the same mode, rounded to six decimals.
- **The change.** It is `value / baseline - 1`, rounded to six decimals.
- **The verdict.**
  - `regressed`: the change is above the tolerance.
  - `improved`: the change is below the negated tolerance.
  - `undecided`: the lane is missing from the baseline, or an absolute count was measured on another PHP
    version than the baseline's.
  - `passed`: any other case.

| Exit | Meaning |
|---:|---|
| 0 | every lane passed or improved |
| 1 | a lane regressed and none is undecided |
| 2 | a lane is undecided; no benchmark, no baseline, no Valgrind, a failed or refused run, or invalid options or configuration |

The instruction baseline is JSON with the following fields:

- `schema_version` is `"1.0"`;
- `php_version` holds the PHP version that measured it;
- `lanes` maps each lane to `{instructions, ratio}`, where `ratio` is null without a reference.

### 7.3 Evidence

`--json` prints one document of
[`performance-evidence-1.0`](../schema/performance-evidence-1.0.schema.json) on standard output. It is
sealed by `evidence_sha256`, the SHA-256 of the compact JSON of the other fields. For `perf:audit` the
metrics are:

- `scope`, the scanned paths relative to the project root (`""` for the root itself);
- `files_scanned`, `duration_ms`, `accepted_by_baseline`, `stale_baseline` and `parse_errors`.

For `perf:cachegrind` the metrics are:

- `measured_php_version`, `baseline_php_version` and `tolerance`;
- `lanes`, one entry per lane with its count, the collector runs of its two runs, its ratio, baseline,
  change and verdict.

## 8. Integration

- **MCP.** `kcode mcp` serves `perf_audit` (`perf:audit --json`) as a read-only tool without arguments.
  `perf:cachegrind` runs for minutes and is not a tool.
- **`kcode assure`.** It has the control `performance` (`perf:audit --json`). No profile selects it; a
  project opts in under `assurance.profiles`. The control leaves `performance-evidence.json` and
  `performance.sarif`.

## 9. Acceptance

- The scanner, the commands and `src/Performance/` pass PHPStan `max` without a baseline. The commands and
  `src/Performance/` pass Psalm `errorLevel="1"` without a baseline, and the scanner passes Psalm at the
  level CI uses for bundled scripts.
- The PHPUnit tests run `perf:cachegrind` with a stand-in for Valgrind and need no Valgrind.
- The PHPUnit tests fail when `rules.performance` of the bundled manifest names other rules, modes,
  commands, settings or Valgrind options than kcode implements, and kcode refuses a manifest whose
  performance rules are incomplete or contradict themselves.
- CI runs `tests/performance-proof.php` with Valgrind, and `kcode perf:audit` on the devkit.

## 10. References

- [ADR-027](../adr/ADR-027-performance-engineering-architecture.md): the decision.
- [ADR-028](../adr/ADR-028-performance-rules-from-the-specification.md): the values come from the
  specification.
- KaririCode Specification 4.8.1, §13.3 (algorithmic cost) and §13.4 (measured performance); errata E-067
  to E-069, E-080 and E-094.
- [SPEC-002](SPEC-002-cli-interface.md): JSON output and exit codes of the CLI.
- [Configuration](../CONFIGURATION.md): the other keys of `devkit.php`.
