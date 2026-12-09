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

## Assurance summary (unreleased)

`kcode assure --evidence=<directory>` records one [assurance run](CLI.md#unified-assurance-run-unreleased)
in an existing directory: the summary `assurance.json`
([schema](schema/assurance-summary-1.0.schema.json), version 1.0) and the reports the controls of the
run write. It is a local export for CI and for any consumer that reads JSON, such as a portal. DevKit
publishes nothing and starts no service.

| File | Written by | Content |
|---|---|---|
| `assurance.json` | `kcode assure` | The summary |
| `security-evidence.json`, `security.sarif` | `security-scan` | Canonical evidence and SARIF 2.1.0 of [`security:scan`](security/SECURITY-SCAN.md) |
| `architecture.json` | `architecture` | The report of `kcode docs:architecture` |
| `knowledge.json` | `documentation` | The knowledge export of `kcode docs:export` |

The run needs the source it is declared for (`--revision`, `--source-sha256`, `--state`), which the
caller measures. It first removes those five files when an earlier run left them, and touches no
other file of the directory.

| Field | Content |
|---|---|
| `schema_version` | `1.0` |
| `project.name` | The name `composer.json` declares, or `null` |
| `context` | The declared `revision`, `source_sha256` and `dirty` state |
| `profile`, `policy` | The profile, the controls that were selected (`id`, `category`, `command`, `required`, and `origin`: `profile` or `project`) and the controls the project removed |
| `results` | For each control, in the order of the policy: `status`, `reason`, `exit_code`, `duration_ms` and `evidence`, the reports it left with their SHA-256 and size |
| `tools` | The DevKit version and the PHP version of the launcher, the `execution` (`host` or `docker`), the SHA-256 of the toolchain lock and the tools the toolchain manifest requires, at their locked versions. With `docker`, the tool commands ran with the PHP of the container, which is not recorded |
| `decision` | The `outcome` (`passed`, `failed` or `incomplete`) and its `reasons`: `control_failed:`, `control_error:`, `required_control_unavailable:` or `control_not_run:` followed by the control |
| `limitations` | Three fixed sentences, repeated under [what the summary establishes](#what-the-summary-establishes) |

The summary holds statuses, exit statuses, durations and digests. It repeats nothing a tool printed:
no finding, no advisory text and no diagnostic. Findings stay on the terminal and in the reports of
their commands.

Before it prints `Summary SHA-256: <digest>`, the run checks what it wrote exactly as `--verify`
does. When that check refuses the export, for example because a report is bound to another commit
than the declared one, the summary is removed and the run ends with exit 2.

### Verification

```bash
kcode assure --verify=<directory> --sha256=<digest the run printed> \
  --revision=<commit> --source-sha256=<sha256> --state=clean \
  [--security-config=<file> --security-config-sha256=<sha256> \
   --security-policy=<file> --security-policy-sha256=<sha256>]
```

Verification needs no project and runs no tool. The consumer supplies the digest and the source it
expects, obtained apart from the directory, and the command checks that:

- `assurance.json` is the file `--sha256` names and is a summary this DevKit release writes, in its
  exact form;
- it was produced for the given revision, source digest and state;
- its decision follows from the results it records;
- every report it names is in the directory, with the recorded size and SHA-256;
- `security-evidence.json` verifies as the evidence of `security:scan` under the owner configuration
  and policy given with the four `--security` options, is of the same source and says what the
  summary records for the control;
- `knowledge.json` passes the integrity check of the knowledge export, is bound to the declared
  revision when `docs:export --provenance` bound it to a commit, and says what the summary records
  for the control.

`security.sarif` and `architecture.json` are held to their digests only. A verified summary repeats
its decision: exit 0 for `passed`, 1 for `failed`, 2 for `incomplete`. A summary that does not verify
ends with exit 2 and one reason, and nothing is established about the source.

| Reason | Meaning |
|---|---|
| `summary-missing` | The directory holds no `assurance.json` of at most 1 MiB. |
| `summary-digest-mismatch` | `assurance.json` is not the file `--sha256` names. |
| `summary-not-admitted` | `assurance.json` is not a summary this DevKit release writes. |
| `context-mismatch` | The summary was produced for another revision, source digest or state. |
| `decision-inconsistent` | The recorded decision does not follow from the recorded results. |
| `evidence-missing` | A report the summary names is not in the directory. |
| `evidence-digest-mismatch` | A report is not the file the summary names. |
| `owner-documents-not-admitted` | The summary names scan evidence and the four `--security` options were not given. |
| `evidence-context-mismatch` | A report was produced for another source than the summary. |
| `evidence-not-verified` | A report is not the unmodified output of its command, or was produced under other owner documents. |
| `evidence-inconsistent` | A report says something else than the result recorded for its control. |

### What the summary establishes

- The revision, the source digest and the state are declared by the caller. Neither the run nor the
  verification measures the source tree.
- A control is judged by the exit status of its command. A tool that returns one status for findings
  and for its own failure is recorded as failed.
- Digests are consistency checks, not signatures: whoever can replace the directory and the digest
  can replace the result. Carry the digest apart from the files, for example as a job output. The
  admission of a built artifact with a verifiable provenance is the task of
  [`security:release`](security/SUPPLY-CHAIN.md#release-admission-kcode-securityrelease).
- Verification is not approval: a verified summary can record a failed or an incomplete run.
- A passed run states that the selected commands ended without findings on the declared source. It
  is not a certification and not proof that the project is secure.
