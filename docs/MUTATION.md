# Mutation testing

[Handbook](README.md) · [Evidence](EVIDENCE.md) · [Experimental protocol](mutation-orchestration.md)

## Full gate

Infection modifies production code and runs covering tests. Install a compatible pinned Infection version in devkit.php tools, provision and configure infection.json5. The project owns the source scope, mutators, suites, timeout and thresholds.

```bash
kcode run infection --help
kcode run infection --only-covering-test-cases --no-progress --show-mutations=0
```

The second command runs the configured population if no source/mutation filters are configured. Verify its exit and reports. Use --with-timeouts for strict scoring when supported; archive report paths before a second run.

For Infection 0.35.10, conventional MSI counts test and static-analysis kills, errors, syntax errors and timeouts in the numerator; skipped and ignored mutants are excluded from the denominator. Covered MSI excludes uncovered mutants too. Strict scoring removes timeouts from the numerator. Track each status separately; do not average shard scores.

## Distributed diagnostic (experimental, 1.3.0+)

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

The experimental adapter targets Infection 0.35.10. Use clean checkouts, matching locks, identical revision/run identity and fresh build/infection directories. The current protocol uses two workers per shard and a 90% diagnostic threshold; consumer policy is independent. The adapter does not skip initial tests.

```bash
kcode --no-docker evidence mutation-orchestrator plan plan.json --shards 4
# Execute one index per independent runner; collect every output directory.
kcode --no-docker evidence mutation-orchestrator run plan.json results/shard-0 --mode shard --threads 2 --index 0 --trace
# After all four complete:
kcode --no-docker evidence mutation-orchestrator aggregate-shards plan.json results comparison.json --trace --history-output runtime-profile.json
# Next experiment:
kcode --no-docker evidence mutation-orchestrator plan next-plan.json --shards 4 --runtime-history runtime-profile.json
```

The optional debugEvents trace records generated, evaluated and completed mutant IDs, statuses and measured process durations, including skipped outcomes. Native hashes depend on absolute checkout paths; normalized attribute keys preserve multiplicity. Trace overhead must be measured. The first traced run produces history; only later runs can use it to balance costs. Historical scheduling is not certification.

To reuse an existing full run, record its reference in the original checkout with the actual duration and exit, using --trace when it captured events. Add --reference to aggregation. See [protocol](mutation-orchestration.md) for full arguments.

| Measure | Interpretation |
|---|---|
| Maximum shard duration | Execution critical path, excluding queue and provisioning |
| Sum of shard durations | Runner consumption |
| Native IDs / normalized multiplicities | Population comparison; review differences |
| Status transitions | Investigate errors, timeouts, skips and real nontermination |
| Global MSI pass | Diagnostic, not a replacement for required full gate |

Compare one axis at a time on the same revision, toolchain and comparable runners. Retain all outcomes; never reduce scope or change thresholds just to increase MSI. Use the changed operation with a fetched comparison base for fast local feedback only. Keep full acceptance until independently reviewed parity and repeatable performance are established.

For streamed generation, use DevKit 1.3.1 or later: Infection may declare an unknown initial count (zero). The final population and outcome checks remain mandatory even when the initial count is unknown.
