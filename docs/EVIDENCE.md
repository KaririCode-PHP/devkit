# Shared quality checks and evidence

[Handbook](README.md) · [Mutation testing](MUTATION.md) · [CLI](CLI.md#shared-checks-and-evidence)

These commands are checks a project runs as gates of its own; `kcode quality`
runs none of them.

| Command | Responsibility |
|---|---|
| `kcode complexity [source-dir [baseline.json]]` | Complexity budgets of methods and classes, with an optional baseline the project owns |
| `kcode secret:scan [--self-test]` | Heuristic credential patterns; `--self-test` checks that a planted key is found |
| `kcode sbom [output]` | CycloneDX 1.5 document from the Composer locks |
| `kcode coverage:evidence <coverage.php> <repository> <revision> <run-id> <output.json>` | Line-coverage evidence from a trusted PHPUnit coverage report |

`kcode complexity` applies the budgets of §13 of the KaririCode Specification
to every method under the source directory, `src` by default: the cyclomatic
decisions including the base path (a `match` counts once), the nesting levels
and the parameters. The constructor of a readonly class whose parameters are
all promoted is exempt from the parameter budget, and a class with more public
methods than its budget is reported without failing. The budgets are not
written in `kcode`: they come from `rules.complexity` of the specification
manifest that it bundles, and the summary names the version of the
specification ([ADR-024](adr/ADR-024-specification-manifest.md)). The script
that measures refuses a manifest that counts in another way. A baseline lists
the accepted breaches, each with its reason, and can only shrink: a breach it
does not list fails, and so does an entry that no longer breaches. A baseline
that cannot be read fails too. Since 1.9.0, an entry kept for a hot path, a loop
that a benchmark lane measures (§13.5 of the specification), gives the reason
`hot-path:<benchmark>/<mode>`, optionally followed by a note, and lives as long
as its lane: it fails when `devkit.php` does not declare that lane of
`kcode perf:cachegrind` ([ADR-030](adr/ADR-030-hot-path-complexity-entries.md)).
Since 1.14.0 the check also scores the cognitive complexity of each method and
named function with a scorer of its own and compares it with the ceiling of the
manifest. A baseline cannot accept a cognitive breach
([ADR-040](adr/ADR-040-first-party-cognitive-complexity.md)); the only
exceptions are the four methods of `kariricode/parser` that §13.2 of the
specification names (E-100).
The check parses the code with nikic/php-parser, which the default toolchain
installs.

`kcode coverage:evidence` loads the PHP coverage report PHPUnit wrote, and
loading it executes it: give it only a report that your own trusted run
produced. It reads the report with the php-code-coverage of the toolchain, so
the report must come from the PHPUnit of the toolchain, for example from
`kcode test --coverage-php coverage.php`. It takes the lines from the per-line
data that php-code-coverage marks internal: no public report of php-code-coverage
keeps both the executable lines that no test covered and the methods of an enum.
The tests of Devkit run it on a report of the toolchain version, so a change of
that data fails there first.

`kcode secret:scan` is heuristic. It reports private keys, AWS access key ids,
GitHub and Slack tokens, a user and a password in a URL, and a long quoted
value given to a name such as `password` or `api_key`. An IP address or
`localhost` and a port before the `@` of a URL, as in
`http://127.0.0.1:8080@example.com`, are a host and not a credential, and are
not reported (since 1.5.0). No marker in a file silences a finding.

Since 1.13.0, in a SQL file explicitly beginning with the psql error-stop
setting, the first simple CREATE ROLE statement may bind its password
through a single-quoted psql variable. This token represents an external
value, not the literal password. Only the exact matching token is classified
this way, and only when the variable name appears once in the file; previous
SQL, unknown role options, a repeated variable, or ambiguous syntax retain
the finding. Other credential rules still examine the same token and file.
Direct nonempty SQL password literals (including escape, Unicode and
dollar-quoted forms) are also reported. This is a narrow lexical check,
not a SQL parser, a guarantee that external values are safe, or a substitute
for the full security scan. See PostgreSQL's
[psql variable interpolation](https://www.postgresql.org/docs/17/app-psql.html#APP-PSQL-INTERPOLATION)
and [CREATE ROLE syntax](https://www.postgresql.org/docs/17/sql-createrole.html).

An SBOM does not prove that no vulnerability is present.
[Supply-chain assurance](security/SUPPLY-CHAIN.md) describes what the SBOM
states and what it leaves out.

## Evidence analysis

The reports a project produced feed two kinds of analysis: the operations of
`kcode evidence`, and the mutation orchestration.

```mermaid
flowchart LR
    P["PHPUnit JUnit and coverage"] --> E["Evidence validation"]
    I["Infection reports"] --> E
    E --> Q["Inventory and review queue"]
    E --> H["Test hotspots and audit"]
    T["Mutation event trace"] --> W["Measured runtime plan"]
    W --> S["Independent shards"]
    S --> A["Diagnostic aggregate"]
    I --> A
```

`complexity`, `secret:scan`, `sbom` and `coverage:evidence` are checks every
project can run as gates of its own, and `evidence` analyzes the mutation and
coverage reports a project produced. The mutation orchestration is
experimental: it compares independent partitions with the full-run reference,
and a passing diagnostic is not full acceptance.

The operations of `kcode evidence` feed each other in this order:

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

`kcode evidence` runs Python scripts on the host and needs Python 3.10 or
later. It refuses to run in the container: when Docker mode is on, pass
`--no-docker`. The scripts are allowlisted and written to a fresh temporary
directory for each run, and the command ends with the exit status of the
script.

| Operation | Positional arguments and options |
|---|---|
| `inventory` | `archive revision run_id output [--priority-map file]` |
| `execution-audit` | `archive revision run_id output` |
| `duration-profile` | `junit output --revision REV --run-id RUN [--threshold seconds]` |
| `correlation` | `inventory profile coverage revision run_id output` |
| `validate` | `inventory profile coverage correlation output` |
| `hotspots` | `profile correlation output` |
| `baseline-regression` | `before_inventory after_inventory before_summary after_summary before_metadata after_metadata output [--axis baseline/timeout/concurrency]` |
| `review-queue` | `inventory correlation validation output` |
| `verify-manifest` | `bundle` |
| `skip-audit` | `inventory profile correlation validation output --timeout seconds` |
| `coverage-overlap` | `profile coverage output` |
| `mutation-applicability` (since 2.0.0) | `repository revision admitted-phar trusted-sha256 output --candidate-version 3.0.0` |
| `mutation-orchestrator` | See the [experimental protocol](mutation-orchestration.md) |
| `self-test` | No arguments: runs the tests of the scripts |

`kcode --no-docker evidence <operation> --help` describes an operation. The
inventory archive is a ZIP with `mutations.json`, `summary.json` and
`infection.log` at its root; the operations read those report formats, not
arbitrary files. Most operations assume source paths under `src/`. The
optional priority map assigns a priority by the longest matching source
prefix, which the project defines.

### Example analysis session

The session assumes an initialized project with `unit` and `integration` test
suites, a coverage driver, Infection configured to write its reports to
`build/infection` and a `mutation` Composer script that runs Infection.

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

Keep the same revision and run identity across the inputs. When the full
mutation gate fails, keep its non-zero exit and collect the diagnostics
separately. An error, a timeout or a skipped mutant is not a kill by an
assertion, and a correlation proves neither causality nor equivalence. See
[consumer migration](quality/shared-quality-migration.md).

## Assurance summary

`kcode assure --evidence=<directory>` records one [assurance run](CLI.md#unified-assurance-run)
in an existing directory: the summary `assurance.json`
([schema](schema/assurance-summary-1.0.schema.json), version 1.0) and the reports the controls of the
run write. It is a local export for CI and for any consumer that reads JSON, such as a portal. Devkit
publishes nothing and starts no service.

| File | Written by | Content |
|---|---|---|
| `assurance.json` | `kcode assure` | The summary |
| `security-evidence.json`, `security.sarif` | `security-scan` | Canonical evidence and SARIF 2.1.0 of [`security:scan`](security/SECURITY-SCAN.md) |
| `performance-evidence.json`, `performance.sarif` | `performance` | The evidence and SARIF 2.1.0 of [`perf:audit`](spec/SPEC-015-performance-audit-and-evidence.md) |
| `architecture.json` | `architecture` | The report of `kcode docs:architecture` |
| `knowledge.json` | `documentation` | The knowledge export of `kcode docs:export` |

The run needs the source it is declared for (`--revision`, `--source-sha256`, `--state`), which the
caller measures. It first removes those seven files when an earlier run left them, and touches no
other file of the directory.

| Field | Content |
|---|---|
| `schema_version` | `1.0` |
| `project.name` | The name `composer.json` declares, or `null` |
| `context` | The declared `revision`, `source_sha256` and `dirty` state |
| `profile`, `policy` | The profile, the controls that were selected (`id`, `category`, `command`, `required`, and `origin`: `profile` or `project`) and the controls the project removed |
| `results` | For each control, in the order of the policy: `status`, `reason`, `exit_code`, `duration_ms` and `evidence`, the reports it left with their SHA-256 and size |
| `tools` | The Devkit version and the PHP version of the launcher, the `execution` (`host` or `docker`), the SHA-256 of the toolchain lock and the tools the toolchain manifest requires, at their locked versions. With `docker`, the tool commands ran with the PHP of the container, which is not recorded |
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

- `assurance.json` is the file `--sha256` names and is a summary this Devkit release writes, in its
  exact form;
- it was produced for the given revision, source digest and state;
- its decision follows from the results it records;
- every report it names is in the directory, with the recorded size and SHA-256;
- `security-evidence.json` verifies as the evidence of `security:scan` under the owner configuration
  and policy given with the four `--security` options, is of the same source and says what the
  summary records for the control;
- `knowledge.json` passes the integrity check of the knowledge export, is bound to the declared
  revision when `docs:export --provenance` bound it to a commit, and says what the summary records
  for the control. The bytes inspected are held to the recorded SHA-256 once more, so an export
  replaced after its digest was checked is refused (since 1.5.0).

`security.sarif`, `performance-evidence.json`, `performance.sarif` and `architecture.json` are held to
their digests only. A verified summary repeats its decision: exit 0 for `passed`, 1 for `failed`, 2 for
`incomplete`. A summary that does not verify ends with exit 2 and one reason, and nothing is
established about the source.

| Reason | Meaning |
|---|---|
| `summary-missing` | The directory holds no `assurance.json` of at most 1 MiB. |
| `summary-digest-mismatch` | `assurance.json` is not the file `--sha256` names. |
| `summary-not-admitted` | `assurance.json` is not a summary this Devkit release writes. |
| `context-mismatch` | The summary was produced for another revision, source digest or state. |
| `decision-inconsistent` | The recorded decision does not follow from the recorded results. |
| `evidence-missing` | A report the summary names is not in the directory. |
| `evidence-digest-mismatch` | A report is not the file the summary names. |
| `owner-documents-not-admitted` | The summary names scan evidence and the four `--security` options were not given. |
| `evidence-context-mismatch` | A report was produced for another source than the summary. |
| `evidence-not-verified` | A report is not the unmodified output of its command, or was produced under other owner documents. A knowledge export is also not verified when checking it would not fit the PHP memory limit, which has to hold twelve times its size; raise the limit with `php -d memory_limit=<size>`. |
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
