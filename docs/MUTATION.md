# Mutation testing

[Handbook](README.md) · [Evidence](EVIDENCE.md) · [Experimental protocol](mutation-orchestration.md)

## Full gate

Infection changes the production code and runs the tests that cover each change. Add a pinned, compatible Infection version to `tools` in `devkit.php`, let `kcode` provision it, and configure `infection.json5`. The project owns the source scope, the mutators, the suites, the timeout and the thresholds.

```bash
kcode run infection --help
kcode run infection --only-covering-test-cases --no-progress --show-mutations=0
```

Without source or mutation filters, the second command runs the whole configured population. Check its exit status and its reports. Use `--with-timeouts` for strict scoring when the Infection version supports it, and archive the report paths before a second run.

For Infection 0.35.10, the conventional MSI counts kills by tests and by static analysis, errors, syntax errors and timeouts in the numerator, and excludes skipped and ignored mutants from the denominator. The covered MSI also excludes uncovered mutants. Strict scoring removes timeouts from the numerator. Track each status separately, and do not average the scores of shards.

## Declaration-only applicability (E-102, since 2.0.0)

Specification 4.11.1 §19.4 narrowly governs the **Contract 3.0.0** candidate.
An empty Infection campaign is not itself a pass. From an independently
controlled, clean checkout, obtain the full candidate revision and intended
version from the maintainer, and verify the admitted DevKit PHAR's signature,
provenance and SHA-256 from a separate trusted source. Provision the exact
committed lock using that PHAR. Then use the independently released verifier:

```bash
kcode --no-docker evidence mutation-applicability --help
```

The arguments are repository root, full revision, admitted PHAR path, separately
trusted SHA-256, fresh evidence directory (outside the checkout or ignored),
and the required `--candidate-version 3.0.0`. The verifier independently
reconstructs the committed source and Git export inventory, rejects unexpected
autoload paths, parses each source using the pinned parser, and reruns the
actual tests, coverage export, analyzers and Infection. Its exact candidate
and configuration digests, raw results and report hashes remain in the output.
Exit 0 means the narrow technical proof verified; the result has
`applicability: not_applicable`, `msi: null` and the actual Infection exit
code. Exit 2 means refused or incomplete: perform the ordinary mutation gate.
The reviewer must record the independent decision in the quality record.
No general applicability exception, CI status, admission or release is granted
by the command; ordinary `kcode run infection` semantics are unchanged.

## Distributed diagnostic (experimental)

```mermaid
flowchart TD
    P["Exact source list and toolchain"] --> S["Immutable plan"]
    H["Measured historical costs"] --> S
    S --> A["Shard 0"]
    S --> B["Shard 1"]
    S --> C["Remaining shards"]
    A --> D["Global aggregate"]
    B --> D
    C --> D
    R["Existing full mandatory reference"] --> E["Same-revision comparison"]
    D --> E
    D --> H
```

The experimental adapter targets Infection 0.35.10. Use clean checkouts, matching locks, the same revision and run identity, and a fresh `build/infection` directory for each run. The protocol uses two workers per shard and a diagnostic threshold of 90% for both the MSI and the covered MSI; the project keeps its own policy. The standard profile does not skip the initial test run. The native DevKit diagnostic can reuse a fresh full-suite coverage receipt within the same exact plan (since 1.16.0); see the [protocol](mutation-orchestration.md#native-devkit-coverage-reuse-since-1160-diagnostic).

```bash
kcode --no-docker evidence mutation-orchestrator plan plan.json --shards 4
# Execute one index per independent runner; collect every output directory.
kcode --no-docker evidence mutation-orchestrator run plan.json results/shard-0 --mode shard --threads 2 --index 0 --trace
# After all four complete:
kcode --no-docker evidence mutation-orchestrator aggregate-shards plan.json results comparison.json --trace --history-output runtime-profile.json
# Next experiment:
kcode --no-docker evidence mutation-orchestrator plan next-plan.json --shards 4 --runtime-history runtime-profile.json
```

The optional trace, an Infection `debugEvents` log, records the generated, evaluated and completed mutant IDs, their statuses and the measured process durations, skipped outcomes included. Native hashes depend on the absolute checkout path, while normalized attribute keys preserve multiplicity. Measure the overhead of the trace. The first traced run produces the history, and only later runs can use it to balance costs; a schedule built from history certifies nothing.

To reuse an existing full run, record it as the reference in its original checkout, with its actual duration and exit status, and add `--trace` when it captured events. Then pass `--reference` to the aggregation. The [protocol](mutation-orchestration.md) lists every argument.

| Measure | Interpretation |
|---|---|
| Maximum shard duration | Execution critical path, excluding queue and provisioning |
| Sum of shard durations | Runner consumption |
| Native IDs / normalized multiplicities | Population comparison; review differences |
| Status transitions | Investigate errors, timeouts, skips and real nontermination |
| Global MSI pass | Diagnostic, not a replacement for the required full gate |

Compare one axis at a time, on the same revision and toolchain and on comparable runners. Keep every outcome, and never reduce the scope or change a threshold only to raise the MSI. The `changed` operation, run against a fetched comparison base, gives fast local feedback only. Keep the full gate until an independent review establishes parity and the performance is repeatable.

For streamed generation, use Devkit 1.3.1 or later: Infection may declare an unknown initial count, reported as zero. The final population and outcome checks still apply when the initial count is unknown.


## DevKit self-testing

The DevKit's own mutation configuration runs the pinned Infection tool across the full production
source. Launcher tests participate through the test-only bootstrap described in
[ADR-022](adr/ADR-022-coverage-of-launcher-processes.md).

```bash
composer mutation
```

The Composer alias (since 1.16.0) runs the full campaign on one machine:
`php bin/kcode run infection --threads=4 --with-uncovered --with-timeouts --only-covering-test-cases --no-progress --show-mutations=0`.
Composer disables its own process timeout for this command; Infection's per-mutant timeout,
both quality thresholds and the population of source files are unchanged.

The configuration uses an 80% minimum for both MSI and covered MSI. The configuration retains the raw text, summary and JSON outcomes. CI retains those reports with the toolchain lock. A filtered diagnostic is not a substitute for this campaign.

CI runs the same mutants, mutators, tests and thresholds divided over six runners (since 2.0.0). `Mutation Plan` freezes the
toolchain and assigns each source file to one shard by its measured time (`tests/Mutation/source-seconds.json`; a new file is
estimated by its size). Each `Mutation Shard` starts from those bytes and runs its files. `Full Mutation Campaign`
([`tests/Mutation/shards.py`](../tests/Mutation/shards.py)) then refuses a missing shard, a report or plan that does not match, a
count that does not reconcile and an unexplained exit status, and applies the thresholds of `infection.json5` to the sum, with a
timeout and an uncovered mutant counted as not detected.

When one shard ends much later than the others, renew the measured times from the shards of that run: `gh run download <run>
--pattern 'mutation-shard-*' --dir <folder>`, then `python3 -B tests/Mutation/shards.py seconds <folder>`.

The mutants run there with only the PHP extensions the suite needs, pcov off and OPcache on disk, which shortens the start of
each process. Source, tests and temporary projects are never cached. The first run of the suite in each shard keeps pcov.

On the source of 1.16.0 the divided campaign ([run 52766017430](https://github.com/KaririCode-PHP/devkit/actions/runs/52766017430))
took 8 min 45 s and the campaign of one job ([run 52626367520](https://github.com/KaririCode-PHP/devkit/actions/runs/52626367520))
55 min 10 s, both on PHP 8.4.29 and `ubuntu-24.04`. They hold the same 16,204 mutants, compared by file, line, mutator and diff,
and the same 673 uncovered ones; the strict MSI is 85.08% and 85.13%. 35 mutants ended otherwise, and each has a known cause:

| Mutants | Cause |
| --- | --- |
| 10 | Excimer 1.2.3 aborts its process now and then under load, in both campaigns, which fails the tests of `perf:profile` |
| 9 | The earlier campaign killed them because two tests shared a temporary directory; they really escape |
| 7 | They reached the time limit with the slower PHP and end before it now |
| 5 | A test asks whether pcov is on, and in the shards it is off for the mutants |
| 3 | Endless recursion that ended at the memory limit ends at the time limit now |
| 1 | The earlier campaign skipped it, because its tests together took longer than the time limit; the shard ran it |
