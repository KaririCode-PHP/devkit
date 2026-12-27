# Shared quality tools: consumer migration

[Handbook](../README.md) · [Evidence](../EVIDENCE.md) · [Mutation testing](../MUTATION.md)

This guide maps the quality scripts of KaririCode Parser, the first consumer,
to the shared `kcode` commands that replace them, and orders the switch.

## Boundary

Devkit owns reusable execution, diagnostics and reporting mechanisms.
Consumers own configuration, source directories, accepted complexity breaches,
test fixtures, semantic invariants, mutation policies and required CI gates.
The shared commands do not change acceptance thresholds or mask failures.

## PHP checks

| Parser script | `kcode` command | Consumer policy |
|---|---|---|
| `tools/complexity.php` | `kcode complexity src tools/complexity-baseline.json` | Keep the baseline and the existing limits. |
| `tools/secret-scan.php` | `kcode secret:scan` | Run both the scan and its self-test. |
| `tools/sbom.php` | `kcode sbom sbom.cdx.json` | Keep the artifact retention, the lock provenance and the output path. |
| `tools/quality/coverage-evidence.php` | `kcode coverage:evidence` | Keep the source layout, the revision and the run identity. |

## Cognitive-complexity extension (since 1.14.0)

Only migrate after verifying the admitted, signed DevKit release and its
Specification pin. For a root PHPStan configuration using the abandoned
`tomasvotruba/cognitive-complexity` extension, replace the include with
`.kcode/cognitive/extension.neon` and retain the existing
`cognitive_complexity` parameters, paths and exclusions. The E-099 method
limit remains 15; keep any stricter method and independent class limits.
Nonempty dependency-tree selectors prevent migration until independently
verified controls are available ([ADR-040](../adr/ADR-040-first-party-cognitive-complexity.md)).

Remove the abandoned tool pin from `devkit.php` and regenerate the governed
tool lock without unrelated dependency updates. Review the exact package
metadata diff, run `kcode init --lock` and verify the generated extension
before `kcode quality` and the existing `kcode complexity` gate.
A project that only installed the old package but did not include its rule
must retain its existing complexity gate. A successful lock migration is
not component admission; execute all applicable gates on the exact candidate.

Release 1.14.1 additionally supports the four exact Parser exceptions authorized by
Specification 4.10.3 E-100. Their signed source, recorded method fingerprint and
performance lane must match; any other finding remains subject to the ordinary
ceiling. Do not carry file-wide ignores forward.

## Evidence operations

Release 1.3.0 added eleven evidence operations, the experimental mutation
orchestration and runtime profiling: see [evidence](../EVIDENCE.md) and
[mutation testing](../MUTATION.md). The operations keep the Infection JSON and
text formats, the PHPUnit formats and the `src/` layout the Parser scripts
used. Python 3 is an optional host dependency that no ordinary PHP or Docker
workflow needs.

| Parser script | `kcode` operation |
|---|---|
| `mutation-inventory.py` | `kcode evidence inventory` |
| `mutation-execution-audit.py` | `kcode evidence execution-audit` |
| `phpunit-duration-profile.py` | `kcode evidence duration-profile` |
| `mutation-test-correlation.py` | `kcode evidence correlation` |
| `validate-mutation-evidence.py` | `kcode evidence validate` |
| `mutation-test-hotspots.py` | `kcode evidence hotspots` |
| `mutation-baseline-regression.py` | `kcode evidence baseline-regression` |
| `mutation-review-queue.py` | `kcode evidence review-queue` |
| `verify-mutation-manifest.py` | `kcode evidence verify-manifest` |
| `mutation-skip-audit.py` | `kcode evidence skip-audit` |
| `test-coverage-overlap.py` | `kcode evidence coverage-overlap` |

```bash
kcode --no-docker evidence self-test
kcode --no-docker evidence inventory reports.zip "$REVISION" "$RUN_ID" inventory.csv --priority-map tools/quality/mutation-priorities.json
```

The priority map is the consumer's explicit policy. Without it, every row
receives the neutral review priority; with it, the longest matching `src/`
prefix wins. The classification of observed statuses and the mutation
fingerprint format are those of the Parser scripts.

## Remaining candidates

Parameterize source roots, mutation configuration, PHPUnit selection and
replay probes before promoting the benchmark and replay tooling.
Replay is diagnostic execution of trusted mutant sources in a disposable
checkout, not an Infection kill or an adjusted MSI. It requires explicit consent
and a hard watchdog.

Keep in the Parser its corpus-parse, differential and roundtrip checks, parser
fuzzing, recovery, streaming-memory, semantic-performance, node-kind-census
and representations, and its own P0 certification policy. The orchestration
of a certification can be shared later, but the project still owns its stages
and its evidence contract.

## Release sequencing

1. Run the Devkit test suite, static checks and PHAR smoke test.
2. Release a new immutable Devkit version and publish the verified PHAR digest.
3. Update the Parser's pinned version and SHA-256, including manual benchmark CI.
4. Switch the consumer's Composer scripts and CI coverage command. Preserve the
   Parser's complexity baseline, Infection configuration and required gate names.
5. Run PHP 8.4 and 8.5 acceptance and compare real evidence with the last baseline.
6. Remove migrated duplicates only after the new commands pass from the pinned PHAR.

No consumer should reference an unpublished version, use an unpinned latest
artifact, or remove its working tools prematurely.
