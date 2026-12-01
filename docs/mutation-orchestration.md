# Mutation orchestration (experimental)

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
