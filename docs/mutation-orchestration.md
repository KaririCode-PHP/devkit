# Mutation orchestration (experimental)

[Handbook](README.md) · [Mutation guide](MUTATION.md) · [Evidence](EVIDENCE.md)

This experimental protocol is introduced in 1.3.0. It is not available in v1.2.2. Publication does not establish equivalence or authorize replacement of full gates.

The host-only `kcode evidence mutation-orchestrator` command targets the pinned Infection 0.35.10 detailed report format. Run from a clean project checkout with an initialized, locked kcode toolchain and no preexisting build/infection directory. Use Python 3.10+.

- `plan plan.json --shards 4` enumerates the actual configured Infection source set and partitions it deterministically by file bytes. Supply `--weights weights.json` with positive integer historical costs keyed by every source path to improve balance.
- `run plan.json results/baseline --mode full --threads 2` records a complete baseline.
- `run plan.json results/workers --mode full --threads 4` benchmarks concurrency.
- `run plan.json results/shard-0 --mode shard --threads 2 --index 0` runs the selected partition. Repeat on independent clean runners for every index. Each run verifies the exact selected source list.
- `aggregate plan.json results comparison.json` checks provenance, detailed report counts, normalized mutation fingerprints and global weighted scores. It reports strict-timeout metrics separately. Skipped mutants lack detailed JSON identities, so any skipped outcome prevents a claim of full identity parity. A matching fingerprint multiset is evidence, not proof of unique Infection IDs.
- `changed --base origin/main` provides a diagnostic changed-file run after the base is fetched.

All experiments preserve the project's original mutators, timeouts, test selection and configured thresholds. Shard-local exit codes are recorded, not interpreted as global acceptance. The aggregate reports the 90% Parser comparison threshold for this pilot; consumers must retain their own mandatory gate. A failed baseline, missing report, mismatched population, or changed execution outcomes must be investigated before replacing any gate. No dry-run, skipped initial tests or cross-run coverage reuse is used. File size is only a proxy; compare observed shard runtimes before tuning weights. Timing excludes runner queue/provisioning and aggregate overhead. The full CI gate remains mandatory.

## Nonblocking aggregation

`aggregate-shards plan.json results comparison.json` runs immediately after the shards finish. `record-reference build/infection --seconds N --exit-code N` describes an already completed full mandatory run without executing Infection again. Supply `--reference build/infection` to aggregate-shards for same-run, same-revision parity checks. `plan --history-report mutations.json` weights observed per-file mutation counts, with a fixed 20x timeout heuristic and median density fallback for new files. This is not measured per-file runtime. The process output is streamed and a 15-second heartbeat shows elapsed time without claiming a per-mutant progress percentage.

## Measured mutation cost and population reconciliation

For Infection 0.35.10, `run --trace` enables a temporary root configuration containing only an extra debugEvents log. It retains the original configuration, mutators, timeouts and test selection. `record-reference --trace` consumes a trace from an existing full run. `aggregate-shards --trace --history-output runtime-profile.json` validates each compact trace against the report and combines generated, evaluated and completed native IDs, including skipped mutants. The reference comparison reports missing/extra IDs, normalized population multisets and exact status transitions. Native hashes depend on checkout path; normalized attribute keys preserve multiplicity. `plan --runtime-history runtime-profile.json` uses measured process seconds plus a small dispatch-cost floor and median source density for new files. Raw traces contain process output and are not published by this adapter. Trace collection overhead and timing variance must be measured before adoption. No certification substitution is authorized.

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

On each independent shard runner, invoke run --mode shard --threads 2 --index INDEX --trace with that runner's own index and a unique output directory. Transfer only the required output artifacts. The full-run reference needs reference.json, mutations.json and runtime-profile.json. Keep raw events.jsonl restricted: it includes process command lines and output.

After collecting all partitions, aggregate immediately without waiting for the reference. When the mandatory reference arrives, run the comparison again without rerunning Infection:

```bash
kcode --no-docker evidence mutation-orchestrator aggregate-shards \
  plan.json results comparison.json --trace --history-output runtime-profile.json

kcode --no-docker evidence mutation-orchestrator aggregate-shards \
  plan.json results parity.json --reference reference \
  --trace --history-output runtime-profile.json
```

Here reference is the directory containing the full-run reference artifacts. An incomplete or inconsistent manifest/profile must fail reconciliation. A valid diagnostic with differing outcomes is still a diagnostic, not acceptance.

## Interpreting performance

Compare elapsed execution time, maximum shard duration, aggregate worker time, provisioning/queue overhead and peak memory separately. Benchmark 4, 6 and 8 independent shards only when the CI runner budget permits; the adapter accepts explicit shard counts, while workflow scheduling belongs to the consumer. Repeated same-revision measurements are needed to distinguish environment noise from real gains.

The measured runtime profile is a scheduling input for the next plan, not proof that the next run has identical mutants. Keep a file-size fallback when history is absent and validate each new source list. A long-lived process timeout is not necessarily an infinite loop; inspect actual status transitions and relevant tests. Do not claim that profiling has removed timeouts or that sharding is certified until real experiments establish those results.

### Streaming population counts (1.3.1)

Infection 0.35.10 uses `IterableCounter::UNKNOWN_COUNT = 0` when a generator is not buffered before execution. This initial event does not assert that zero mutants exist. Accept only an integer zero sentinel or an exact positive final count. Final generation, evaluation and completion identities and all detailed report counters must still reconcile; missing records are never accepted. A real traced smoke test is required before consumers enable the diagnostic.
