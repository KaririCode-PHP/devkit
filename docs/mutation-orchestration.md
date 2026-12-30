# Mutation orchestration (experimental)

[Handbook](README.md) · [Mutation guide](MUTATION.md) · [Evidence](EVIDENCE.md)

This protocol is experimental. It does not establish that a distributed run is equivalent to a full run, and it does not authorize replacing a full gate.

This repository uses `plan` and `run` for its own gate. What makes that a gate is not this protocol: [`tests/Mutation/shards.py`](../tests/Mutation/shards.py) proves that the shards are one complete campaign and applies the thresholds to the sum ([Mutation](MUTATION.md#devkit-self-testing)).

The host-only `kcode evidence mutation-orchestrator` command reads the detailed report format of Infection 0.35.10. Run it from a clean project checkout, with an initialized and locked toolchain and no `build/infection` directory left from an earlier run, and with Python 3.10 or later.

- `plan plan.json --shards 4` enumerates the actual configured Infection source set and partitions it deterministically by file bytes. Supply `--weights weights.json` with positive integer historical costs keyed by every source path to improve balance.
- `run plan.json results/baseline --mode full --threads 2` records a complete baseline.
- `run plan.json results/workers --mode full --threads 4` benchmarks concurrency.
- `run plan.json results/shard-0 --mode shard --threads 2 --index 0` runs the selected partition. Repeat on independent clean runners for every index. Each run verifies the exact selected source list.
- `aggregate plan.json results comparison.json` checks provenance, detailed report counts, normalized mutation fingerprints and global weighted scores. It reports strict-timeout metrics separately. Skipped mutants lack detailed JSON identities, so any skipped outcome prevents a claim of full identity parity. A matching fingerprint multiset is evidence, not proof of unique Infection IDs.
- `changed --base origin/main` provides a diagnostic changed-file run after the base is fetched.

All experiments preserve the project's original mutators, timeouts, test selection and configured thresholds. Shard-local exit codes are recorded, not interpreted as global acceptance. The aggregate reports whether both the MSI and the covered MSI reach 90%, the threshold of the first experiment, on KaririCode Parser; a project keeps its own mandatory gate. A failed baseline, missing report, mismatched population, or changed execution outcomes must be investigated before replacing any gate. The standard profile does not use a dry run, skip initial tests or reuse coverage across runs. The native DevKit diagnostic below can share a fresh passing coverage run within one exact plan. File size is only a proxy; compare observed shard runtimes before tuning weights. Timing excludes runner queue/provisioning and aggregate overhead. The full CI gate remains mandatory.

## Nonblocking aggregation

`aggregate-shards plan.json results comparison.json` runs immediately after the shards finish. `record-reference build/infection --seconds N --exit-code N` describes an already completed full mandatory run without executing Infection again. Supply `--reference build/infection` to aggregate-shards for same-run, same-revision parity checks. `plan --history-report mutations.json` weights observed per-file mutation counts, with a fixed 20x timeout heuristic and median density fallback for new files. This is not measured per-file runtime. The process output is streamed and a 15-second heartbeat shows elapsed time without claiming a per-mutant progress percentage.

## Measured mutation cost and population reconciliation

For Infection 0.35.10, `run --trace` enables a temporary root configuration containing only an extra debugEvents log. It retains the original configuration, mutators, timeouts and test selection. `record-reference --trace` consumes a trace from an existing full run. `aggregate-shards --trace --history-output runtime-profile.json` validates each compact trace against the report and combines generated, evaluated and completed native IDs, including skipped mutants. The reference comparison reports missing/extra IDs, normalized population multisets and exact status transitions. Native hashes depend on checkout path; normalized attribute keys preserve multiplicity. `plan --runtime-history runtime-profile.json` uses measured process seconds plus a small dispatch-cost floor and median source density for new files. Raw traces contain process output, and the adapter publishes none. Measure the overhead of trace collection and the timing variance before adopting it. A traced run does not replace certification.

## Same-run traced reference recipe

Prepare the toolchain and immutable plan first. Every runner must receive the same plan, use the same revision and locked dependencies, and expose the same run identity. For local sequential experiments use disposable worktrees or archive/remove generated report directories between executions. Do not overwrite the full-run reference.

```bash
# Run once to produce the immutable plan.
kcode --no-docker evidence mutation-orchestrator plan plan.json --shards 4

# On the mandatory full-run runner, add only the diagnostic log.
# Assumes the project's required Infection command uses these options.
set -e
mkdir -p build/infection
kcode --no-docker evidence mutation-orchestrator trace-config
trap 'rm -f .infection-trace.json5' EXIT
set +e
/usr/bin/time -f '%e' -o build/infection/reference-seconds.txt \
  php .kcode/vendor/bin/infection --configuration=.infection-trace.json5 \
    --only-covering-test-cases --no-progress --show-mutations=0
status=$?
set -e
kcode --no-docker evidence mutation-orchestrator record-reference build/infection \
  --seconds "$(cat build/infection/reference-seconds.txt)" --exit-code "$status" --trace
# Preserve the mandatory gate's result.
exit "$status"
```

On each independent shard runner, invoke `run --mode shard --threads 2 --index INDEX --trace` with that runner's own index and a unique output directory. Transfer only the required output artifacts. The full-run reference needs `reference.json`, `mutations.json` and `runtime-profile.json`. Keep the raw `events.jsonl` restricted: it includes process command lines and output.

After collecting all partitions, aggregate immediately without waiting for the reference. When the mandatory reference arrives, run the comparison again without rerunning Infection:

```bash
kcode --no-docker evidence mutation-orchestrator aggregate-shards \
  plan.json results comparison.json --trace --history-output runtime-profile.json

kcode --no-docker evidence mutation-orchestrator aggregate-shards \
  plan.json results parity.json --reference reference \
  --trace --history-output runtime-profile.json
```

Here `reference` is the directory that holds the full-run reference artifacts. An incomplete or inconsistent manifest or profile fails the reconciliation. A valid diagnostic with differing outcomes is still a diagnostic, not acceptance.

## Interpreting performance

Compare elapsed execution time, maximum shard duration, aggregate worker time, provisioning/queue overhead and peak memory separately. Benchmark 4, 6 and 8 independent shards only when the CI runner budget permits; the adapter accepts explicit shard counts, while workflow scheduling belongs to the consumer. Repeated same-revision measurements are needed to distinguish environment noise from real gains.

The measured runtime profile is a scheduling input for the next plan, not proof that the next run has identical mutants. Keep a file-size fallback when history is absent and validate each new source list. A long-lived process timeout is not necessarily an infinite loop; inspect actual status transitions and relevant tests. Do not claim that profiling has removed timeouts or that sharding is certified until real experiments establish those results.

## Streaming population counts

Since Devkit 1.3.1, the adapter accepts the unknown initial count of a streamed generation. Infection 0.35.10 uses `IterableCounter::UNKNOWN_COUNT = 0` when a generator is not buffered before execution. This initial event does not assert that zero mutants exist. Accept only an integer zero sentinel or an exact positive final count. Final generation, evaluation and completion identities and all detailed report counters must still reconcile; missing records are never accepted. A real traced smoke test is required before consumers enable the diagnostic.

## Native DevKit coverage reuse (since 1.16.0, diagnostic)

The native DevKit profile preserves its original source population, mutators, timeout,
uncovered outcomes and strict timeout scoring. It accepts the native JSON and text
summary only when every count reconciles. The existing aggregate diagnostic threshold
of 90% does not replace the DevKit's configured gate.

A successful full PHPUnit run can produce the XML and JUnit reports once for all
shards. The receipt binds the reports to the exact clean checkout, plan, run, locks,
installed package manifests, PHP runtime and absolute checkout path. Shards must
verify the same receipt before reusing it. A failing, missing, changed or mismatched
report is rejected, as are mixed receipts. This does not reuse mutant outcomes from
another revision and does not change the mandatory full CI campaign.

Use separate isolated workers with the same absolute checkout path and toolchain.
Store the coverage and result directories outside the checkout or in an ignored
build directory. Capture the full test exit and the raw reports; do not supply a
filtered or external coverage report.

```bash
php bin/kcode --no-docker evidence mutation-orchestrator plan build/plan.json --native-devkit --shards 4
php bin/kcode --no-docker evidence mutation-orchestrator prepare-coverage build/plan.json build/shared-coverage
php bin/kcode --no-docker evidence mutation-orchestrator run build/plan.json build/results/shard-0 --mode shard --index 0 --threads 2 --coverage build/shared-coverage
```

Collect all shard results before aggregating. Measure preparation, transfer and
worker duration separately. On DevKit revision `4a616d2`, PHP 8.4.29, PHPUnit
12.5.52 and the same Infection 0.35.10 toolchain lock as the hosted campaign,
a scoped diagnostic of `AgentSkillCommand` and `Decoded` produced identical
59 mutant identities and outcomes (57 killed, two escaped) with and without the
fresh coverage. Mutation invocation time was 5.322 s versus 3.025 s; standalone
coverage preparation took 3.655 s. This is not a full-population performance
or admission result. Full-population parity, exact candidate admission and
independent review are still required before enabling the diagnostic in CI.
