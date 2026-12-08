# Shared quality checks and evidence

[Handbook](README.md) · [Mutation](MUTATION.md)

> Introduced in 1.3.0; unavailable in v1.2.2. Verify the release before migrating required gates. Mutation orchestration remains experimental.

| Command | Responsibility |
|---|---|
| kcode complexity src baseline.json | Method budgets and optional consumer-owned baseline |
| kcode secret:scan / --self-test | Heuristic secret patterns and scanner tests |
| kcode sbom sbom.cdx.json | CycloneDX 1.5 from Composer locks |
| kcode coverage:evidence coverage.php ROOT REVISION RUN_ID lines.json | Trusted PHPUnit coverage export |

Complexity enforces the Spec V4.3.3 §13 limits: 10 cyclomatic decisions including the base path, 3 nesting levels and 4 parameters, with readonly promoted-constructor exemption. Explicit missing or stale baselines fail. Include nikic/php-parser in the toolchain. Coverage export needs phpunit/php-code-coverage and executes trusted PHP reports: never load an untrusted report. Secret scan is heuristic; SBOM does not prove vulnerability absence. What the SBOM states and what it leaves out is described in [supply chain](security/SUPPLY-CHAIN.md).

```mermaid
flowchart TD
    A["Infection report ZIP"] --> I["Inventory CSV"]
    B["JUnit XML"] --> P["Duration profile"]
    C["Trusted PHP coverage"] --> L["Line coverage JSON"]
    I --> R["Correlation"]
    P --> R
    L --> R
    R --> V["Validation"]
    V --> Q["Review queue and skip audit"]
    R --> H["Hotspots"]
    P --> O["Coverage overlap"]
    L --> O
```

Evidence commands require host Python 3.10+. Initialize the toolchain and use kcode --no-docker evidence. Scripts are allowlisted and materialized in a temporary workspace; process status is preserved.

| Operation | Positional arguments and options |
|---|---|
| inventory | archive revision run_id output [--priority-map file] |
| execution-audit | archive revision run_id output |
| duration-profile | junit output --revision REV --run-id RUN [--threshold seconds] |
| correlation | inventory profile coverage revision run_id output |
| validate | inventory profile coverage correlation output |
| hotspots | profile correlation output |
| baseline-regression | before_inventory after_inventory before_summary after_summary before_metadata after_metadata output [--axis baseline/timeout/concurrency] |
| review-queue | inventory correlation validation output |
| verify-manifest | bundle |
| skip-audit | inventory profile correlation validation output --timeout seconds |
| coverage-overlap | profile coverage output |
| mutation-orchestrator | [Detailed protocol](mutation-orchestration.md) |
| self-test | No additional arguments |

Use each operation's --help. The inventory ZIP contains mutations.json, summary.json and infection.log at its root. Use compatible report schemas, not arbitrary files. Most legacy analysis operations assume src/ paths. The optional priority map matches the longest consumer-owned source prefix.

## Example analysis session

Assumes an initialized project with unit,integration suites, coverage driver, configured Infection report paths and a project-defined composer mutation command.

```bash
set -e
mkdir -p build/evidence
REVISION="$(git rev-parse HEAD)"
RUN_ID="${GITHUB_RUN_ID:-local}:${GITHUB_RUN_ATTEMPT:-1}"
kcode --no-docker evidence self-test
kcode --no-docker test --testsuite=unit,integration \
  --log-junit build/evidence/junit.xml --coverage-php build/evidence/coverage.php
kcode --no-docker coverage:evidence build/evidence/coverage.php "$PWD" "$REVISION" "$RUN_ID" build/evidence/lines.json
kcode --no-docker evidence duration-profile build/evidence/junit.xml build/evidence/profile.json --revision "$REVISION" --run-id "$RUN_ID"
composer mutation
(cd build/infection && python3 -m zipfile -c ../evidence/infection.zip mutations.json summary.json infection.log)
kcode --no-docker evidence inventory build/evidence/infection.zip "$REVISION" "$RUN_ID" build/evidence/inventory.csv
kcode --no-docker evidence correlation build/evidence/inventory.csv build/evidence/profile.json build/evidence/lines.json "$REVISION" "$RUN_ID" build/evidence/correlation.json
kcode --no-docker evidence validate build/evidence/inventory.csv build/evidence/profile.json build/evidence/lines.json build/evidence/correlation.json build/evidence/validation.json
kcode --no-docker evidence review-queue build/evidence/inventory.csv build/evidence/correlation.json build/evidence/validation.json build/evidence/review-queue.json
```

Preserve revision and run identity across inputs. If the full mutation gate fails, preserve its nonzero exit and collect diagnostics separately. An error, timeout or skipped mutant is not an assertion kill. Correlation does not prove causality or equivalence. See [consumer migration](quality/shared-quality-migration.md).
