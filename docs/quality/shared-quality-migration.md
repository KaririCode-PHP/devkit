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

## Remaining candidates

Promote the reusable mutation inventory, execution audit, test duration profile,
coverage correlation and overlap, structural validation, review queue, hotspots,
baseline regression and manifest verification into a versioned evidence module.
Keep the current report schemas and test fixtures during transfer.
The current Python implementations require an explicit optional Python 3 runtime;
do not silently add it to the ordinary PHP CLI or Docker requirements.

Separate the parser-specific priority map in mutation-inventory.py from inventory
reconciliation. Parameterize source roots, mutation configuration, PHPUnit
selection and replay probes before promoting the benchmark and replay tooling.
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
