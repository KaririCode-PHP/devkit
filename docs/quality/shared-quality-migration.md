# Shared quality tools: consumer migration

## Boundary

DevKit owns reusable execution, diagnostics and reporting mechanisms.
Consumers own configuration, source directories, accepted complexity breaches,
test fixtures, semantic invariants, mutation policies and required CI gates.
The shared commands do not change acceptance thresholds or mask failures.

## First migration wave

| Existing parser script | DevKit command | Consumer policy |
|---|---|---|
| tools/complexity.php | kcode complexity src tools/complexity-baseline.json | Keep the baseline and existing limits. |
| tools/secret-scan.php | kcode secret:scan | Run both the scan and its self-test. |
| tools/sbom.php | kcode sbom sbom.cdx.json | Keep artifact retention, lock provenance and output path. |
| tools/quality/coverage-evidence.php | kcode coverage:evidence | Keep source layout, revision and run identity. |

## Second migration wave: evidence module

The initial evidence module bundled eleven analysis operations. Development source also includes experimental mutation orchestration and runtime profiling; see [evidence](../EVIDENCE.md) and [mutation](../MUTATION.md). These features are not in the published v1.2.2 release.
These commands retain the existing Infection JSON/text and PHPUnit schemas
and the KaririCode src/ layout. Python 3 is an optional host dependency; no
ordinary PHP or Docker workflow implicitly needs it.

| Existing script | DevKit operation |
|---|---|
| mutation-inventory.py | kcode evidence inventory |
| mutation-execution-audit.py | kcode evidence execution-audit |
| phpunit-duration-profile.py | kcode evidence duration-profile |
| mutation-test-correlation.py | kcode evidence correlation |
| validate-mutation-evidence.py | kcode evidence validate |
| mutation-test-hotspots.py | kcode evidence hotspots |
| mutation-baseline-regression.py | kcode evidence baseline-regression |
| mutation-review-queue.py | kcode evidence review-queue |
| verify-mutation-manifest.py | kcode evidence verify-manifest |
| mutation-skip-audit.py | kcode evidence skip-audit |
| test-coverage-overlap.py | kcode evidence coverage-overlap |

```bash
kcode --no-docker evidence self-test
kcode --no-docker evidence inventory reports.zip "$REVISION" "$RUN_ID" inventory.csv --priority-map tools/quality/mutation-priorities.json
```

The priority map is now explicit consumer policy. Without it, rows receive
the neutral review priority; longest matching src/ prefix wins when supplied.
The classification of observed statuses and the mutation fingerprint format
are unchanged.

## Remaining candidates

Parameterize source roots, mutation configuration, PHPUnit selection and
replay probes before promoting the benchmark and replay tooling.
Replay is diagnostic execution of trusted mutant sources in a disposable
checkout, not an Infection kill or an adjusted MSI. It requires explicit consent
and a hard watchdog.

Keep corpus-parse, differential and roundtrip, parser fuzzing, recovery,
streaming-memory, semantic-performance, node-kind-census and representations,
and P0 certification policy in the parser. The orchestration of a certification
can be shared later, but the project still owns its stages and evidence contract.

## Release sequencing

1. Run the DevKit test suite, static checks and PHAR smoke test.
2. Release a new immutable DevKit version and publish the verified PHAR digest.
3. Update the parser's pinned version and SHA-256, including manual benchmark CI.
4. Switch the consumer's Composer scripts and CI coverage command. Preserve the
   parser's complexity baseline, Infection configuration and required gate names.
5. Run PHP 8.4 and 8.5 acceptance and compare real evidence with the last baseline.
6. Remove migrated duplicates only after the new commands pass from the pinned PHAR.

No consumer should reference an unpublished version, use an unpinned latest
artifact, or remove its working tools prematurely.
