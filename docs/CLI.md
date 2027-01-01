# CLI reference

[Handbook](README.md) · [Configuration](CONFIGURATION.md) · [Docker](DOCKER.md)

```text
kcode [--docker|--no-docker] <command> [options] [arguments]
```

`kcode --help` lists the commands of the build in use and `kcode --version`
prints its version; neither reads the project. A command marked
"(unreleased)" exists only on the `main` branch.

## Global options

| Option | Effect |
|---|---|
| `--docker` | Run the command's tools in the generated PHP container. |
| `--no-docker` | Run them on the host, even when `devkit.php` enables Docker. |
| `--untrusted` | Start in untrusted mode: see [startup trust mode](#startup-trust-mode). |
| `-h`, `--help` | List the commands; with `--json` (since 1.5.0), as one [JSON document](#json-output). After a command name, print the help of that command (since 1.5.0). |
| `-V`, `--version` | Print the version. |

The command-line flag takes precedence over the `KCODE_DOCKER` environment
variable, and that variable over `docker.enabled` in `devkit.php`. Arguments
after a literal `--` are passed on unread: `kcode exec -- php script.php
--docker` hands `--docker` to the script.

`kcode <command> --help`, or `-h`, prints the usage line and the description
of the command and exits 0. It installs no toolchain, starts no container and
writes no file (since 1.5.0). `run`, `exec` and `evidence` hand their arguments
to another program, so for them only a `--help` right after the command name
asks for their help: `kcode run infection --help` shows the help of Infection.
A `--help` after a literal `--` is passed on like any other argument.

The CLI uses colours only on a terminal with no non-empty `NO_COLOR` setting.
Its built-in tool runners choose colour flags accordingly; `run` and `exec`
forward arguments to the requested program (since 1.16.0).

## Commands

### Commands by goal

| Goal | Command |
|---|---|
| Provision the toolchain | `kcode init` |
| Style check, static analysis and tests | `kcode quality` |
| Tests, with coverage | `kcode test`, `kcode test --coverage` |
| PHPStan and Psalm | `kcode analyse` |
| Check or fix style | `kcode cs:fix --check`, `kcode cs:fix` |
| Preview or apply refactoring | `kcode rector`, `kcode rector --fix` |
| Style fixes and refactoring together | `kcode format` |
| One tool of the toolchain | `kcode run phpstan analyse` |
| Dependency audit | `kcode security` |
| Secret scan | `kcode secret:scan` |
| Complexity budgets | `kcode complexity` |
| Conformance with the KaririCode Specification | `kcode spec:check` |
| Loops whose cost grows with the square of their array | `kcode perf:audit` |
| Instruction counts of the benchmarks against a baseline | `kcode perf:cachegrind` |
| CycloneDX SBOM | `kcode sbom` |
| Selected controls as one decision | `kcode assure --plan`, `kcode assure` |
| Pinned lock audit with evidence | `kcode security:sca --help` |
| Unified security scan | `kcode security:scan --help` |
| Container image scan, opt-in | `kcode security:image --help` |
| Authorized application scan, opt-in | `kcode security:dast --help` |
| Dependency review by scope | `kcode security:dependencies --help` |
| Release admission | `kcode security:release --help` |
| Preview a migration | `kcode migrate --dry-run` |
| Remove generated reports | `kcode clean` |
| Commands and results as JSON, for tools and agents | `kcode --help --json`, `kcode quality --json` |
| Agent Skill for AI agents | `kcode agent:skill` |
| Adoption exercise packet and evidence comparison (since 1.9.0) | `kcode adoption:review --help` |
| MCP server for AI agents | `kcode mcp` |

The sections below describe each command.

### Toolchain and quality

| Command | Behavior and options |
|---|---|
| `init` | Generate `.kcode/` and install the toolchain. `--config` scaffolds `devkit.php`, `--lock` writes `devkit.lock`, `--skip-install` generates the configuration only. |
| `migrate` | Remove what `kcode` replaces: the Docker scaffolding, the root tool configs and cache paths, and the QA tools and scripts in `composer.json`. `--dry-run` (or `--check`) previews, `--keep-configs` keeps the root configs and offers to set `root_configs`, `-n` (`--no-interaction`) applies every change without asking. |
| `quality` | Style check, PHPStan, Psalm, `config:providers` (since 1.12.0) and PHPUnit, in that order. Every installed tool runs, even after a failure; a tool that is not installed is skipped. The check of providers applies only to a project whose source implements `ConfigProvider`, and the report says so when it does not ([ADR-035](adr/ADR-035-declared-configuration-in-quality.md)). |
| `test` | PHPUnit. `--suite=<name>` selects a test suite and `--coverage` writes an HTML report to `.kcode/build/coverage`; other arguments, such as `--filter`, go to PHPUnit. |
| `analyse` | PHPStan and Psalm. |
| `cs:fix` | PHP-CS-Fixer; `--check` reports without changing files. |
| `rector` | Rector preview; `--fix` applies the changes. |
| `format` | `cs:fix` and `rector --fix`. |
| `run <binary>` | Run a toolchain binary by name with the remaining arguments. |
| `clean` | Remove `.kcode/build/`; `--all` removes the whole `.kcode/`. |

```bash
kcode test --suite=Unit
kcode test --filter=testExample
kcode run phpstan analyse --no-progress
kcode run psalm --show-info=false
kcode cs:fix --check
kcode rector
```

`quality`, `test`, `analyse`, `cs:fix` and `rector` also accept `--json` (since 1.5.0), which prints a
[JSON report](#json-output) instead of the human output.

`kcode run` takes a binary name, not a path. It looks in `.kcode/vendor/bin/`
first and then in the project's `vendor/bin/`, and exits with 127 when neither
holds the binary. An optional tool, such as Infection, joins the toolchain
through the `tools` setting of `devkit.php`. `kcode clean` deletes the reports
in `.kcode/build/`, so archive the ones you need first. Review what `migrate`,
`format` and `rector --fix` change before committing.

```mermaid
flowchart LR
    A["Prepare"] --> B["Style check"] --> C["PHPStan"] --> D["Psalm"] --> P["Declared configuration"] --> E["PHPUnit"] --> F["Report and exit code"]
```

A passing `kcode quality` says nothing about mutation testing or release
readiness: see [Evidence](EVIDENCE.md) and [Mutation testing](MUTATION.md).

### Container

| Command | Behavior and options |
|---|---|
| `up` | Start the PHP container; `--build` rebuilds the image. |
| `down` | Stop and remove the container; `--volumes` (`-v`) also removes its volumes and their data. |
| `shell [shell]` | Open a shell in the container, `sh` by default. |
| `exec <command>` | Run a command in the container. |
| `ps` | Show the state of the project containers. |
| `logs [service]` | Show the container logs; `--follow` keeps reading. |

[Docker](DOCKER.md) describes the generated runtime.

### Shared checks and evidence

| Command | Behavior and options |
|---|---|
| `complexity [source-dir [baseline.json]] [--json]` | Check the complexity budgets of methods and classes; exit 1 on a hard violation. `--json` (since 1.16.0) emits the standard quality-tool report with exit 0 for a completed pass, 1 for findings, or 2 for an incomplete check. Since 1.5.0 an option, a third argument or a missing source directory exits 2. Since 1.6.0 the budgets come from the [bundled specification](#specification-conformance), and the summary names its version. Since 1.14.0 it also checks the cognitive complexity of each method and named function, which no baseline entry accepts ([ADR-040](adr/ADR-040-first-party-cognitive-complexity.md)). Since 1.9.0 a baseline entry whose reason is `hot-path:<benchmark>/<mode>` keeps a breach for a hot path (§13.5 of the specification) and passes only while `devkit.php` declares that lane of `perf:cachegrind`; when the `performance` entry cannot be read, such an entry exits 2 ([ADR-030](adr/ADR-030-hot-path-complexity-entries.md)). Since 2.0.0 a source file that does not parse, a baseline it cannot use or a missing toolchain is named in one line; earlier releases printed a PHP trace. |
| `secret:scan` | Scan the project files for credential patterns; `--self-test` checks that a planted key is found. Use `--json` for a tool report (since 2.0.0). Unknown arguments exit 2. Exit 1 on a finding, and since 2.0.0 exit 2 when a file cannot be read or the scan cannot start, which earlier releases ended with a PHP error or with 1. |
| `sbom [output]` | Write a CycloneDX 1.5 document from the Composer locks. Since 1.4.0 it also records scopes, the dependency graph and unresolved requirements. Since 1.5.0 an option or a second argument exits 2 and writes nothing, where 1.4.0 and earlier wrote the document to a file of that name. Since 2.0.0 a manifest or a lock it cannot use, or an output it cannot write, exits 2 with one line that says what is wrong; earlier releases printed a PHP trace and exited 255, or passed. |
| `config:providers [source-dir] [--json]` | (since 1.12.0) Build each class of `src/` that implements `KaririCode\Contract\Configuration\ConfigProvider` and check its namespace, defaults and schema against each other: one owner per namespace, no key written twice, a type for each default, a type that exists for each key and a default of that type or null, which `kariricode/configurator` accepts under any type. It runs the code of the project on the project's own `vendor/`. Exit 1 when a provider disagrees with itself, 2 when one could not be asked or, since 2.0.0, a source file cannot be read or `vendor/autoload.php` does not load. It does not boot the component, so a pass is not evidence that the component works with the configuration. `--json` (since 1.16.0) emits the standard quality-tool report with the same check outcome. |
| `evidence architecture-policy-check <policy> <policy-sha256> <catalog>` | Experimental [policy preflight](spec/EXPERIMENT-ARCHITECTURE-PREFLIGHT.md). Exit 0 for a valid plan and 2 for invalid or incomplete input. The 4.12.0 profile is there since 2.0.0. |
| `coverage:evidence <coverage.php> <repository> <revision> <run-id> <output.json>` | Export trusted PHPUnit line-coverage evidence. Exit 2 when the toolchain, the report or a line of it cannot be used. |
| `evidence <operation>` | Analyze mutation and coverage evidence with host Python; without an operation it lists them. |

[Evidence](EVIDENCE.md) describes each check, its inputs and its limits.

### Performance

| Command | Behavior and options |
|---|---|
| `perf:audit [<path>...] [--baseline=<file>] [--sarif=<file>] [--json]` | Report the loops whose cost grows with the square of their array: `in_array()` or `array_search()` on an array the loop appends to (`KC-PERF-001`), an array rebuilt by `array_merge()` on each iteration (`KC-PERF-002`), and a queue drained by `array_shift()` (`KC-PERF-003`); since 1.9.0, `array_unshift()` on an array the loop keeps (`KC-PERF-004`), `in_array()` over `array_keys()` (`KC-PERF-005`), a queue drained by `array_splice($a, 0, 1)` (`KC-PERF-006`), and an array rebuilt with the spread operator (`KC-PERF-007`) or the union operator (`KC-PERF-008`) on each iteration. Each rule is proved by a measurement that CI repeats. A baseline entry is stale only for a file the run scanned. Exit 0 passed, 1 a finding the baseline does not accept or a stale baseline entry, 2 the audit could not run, a path lies outside the project, or a file does not parse or, since 2.0.0, cannot be read. |
| `perf:cachegrind [--mode=<modes>] [--json]`, `perf:cachegrind --update-baseline` | Count with Valgrind the instructions of one steady pass of each benchmark `devkit.php` declares, without OPcache, with OPcache or with the tracing JIT, and compare them with the committed baseline. `--update-baseline`, alone, rewrites the baseline for every configured mode. Each run proves it ran in its mode. Exit 0 passed, 1 a lane above the baseline by more than the tolerance, 2 undecided or not measured. |
| `perf:profile <script.php> [--period-ms=10] [--json]` | Collect native wall-clock stack samples with Excimer in a trusted local PHP workload. Use `--no-docker`. Exit 0 collected, 2 incomplete, including missing extension, child failure, timeout or no samples. It does not establish request attribution or measure overhead. |

[SPEC-015](spec/SPEC-015-performance-audit-and-evidence.md) defines the rules, the steady pass, the modes,
the baselines and the evidence; [ADR-027](adr/ADR-027-performance-engineering-architecture.md) says why a
rule needs a measurement. The rules of `perf:audit` and the defaults of `perf:cachegrind` come from §13.3
and §13.4 of the bundled KaririCode Specification ([ADR-028](adr/ADR-028-performance-rules-from-the-specification.md)).

```bash
kcode perf:audit --sarif=build/perf.sarif
kcode perf:cachegrind --update-baseline   # once, then review and commit the baseline
kcode perf:cachegrind --json > build/instructions.json
```

### Specification conformance

| Command | Behavior and options |
|---|---|
| `spec:check` | Check the project against the KaririCode Specification that `kcode` bundles; `--json` prints one [JSON document](#json-output). It runs no tool and writes no file. |

`kcode` bundles the `manifest.json` that the specification repository
(`KaririCode-PHP/specification`) generates from its text, with a pin that
names the commit and the SHA-256 of the manifest, and refuses a manifest that
differs from its pin. The rules of `complexity` and `spec:check` come from that
manifest, and `spec:check` prints its version and the commit it came from
([ADR-024](adr/ADR-024-specification-manifest.md)).

`spec:check` reads two things:

- the declarations of `composer.json` under the key the manifest names,
  `extra.kariricode` (§4): the ARFA level and version and the ASVS level are
  required, and `spec`, the version of the specification the component was
  verified against, is recommended. A declaration made beside the key, such as
  `extra.arfa`, fails, since nothing reads it there.
- the configuration committed at the root (§29.1), the file each tool reads
  first: the PHPStan level and baseline, the Psalm `errorLevel` and baseline,
  the PHP-CS-Fixer rule set and the PHPUnit attributes that fail a run. It
  also fails a project whose `devkit.php` does not set `root_configs`, since
  `kcode` then runs its generated configuration instead.

Each check is passed, warning, failed or incomplete. A warning does not fail:
a `spec` other than the bundled version, an ARFA level declared without
`arfa.version`, or a rule-set name the specification accepts in place of the
current one. A check is incomplete when a file cannot be read, or when only a
file it includes could set the value. The result is `passed` (exit 0),
`failed` (exit 1) or `incomplete` (exit 2, also for an unreadable
`composer.json`), the exit statuses the specification gives its security gate;
incomplete wins over failed.

The ASVS component minimum check (since 1.13.0) consumes the generated §22
minimums, when available in the bundled manifest. Local feedback reads the
canonical package name from `composer.json`; this alone is not an identity
proof. An independent owner-controlled caller can use
`--repository=KaririCode-PHP/<name>` to bind that declaration to the expected
repository and reject a renamed package. The caller must obtain that identity
outside the candidate and validate it independently; the option does not
authenticate the caller or establish an admission verdict. Historical manifests
without component minima retain their declaration-only check in local mode, but
return an incomplete result when an expected repository is supplied. The
owner-bound JSON report includes `expected_repository`.
Unknown or repeated arguments exit 2.

```bash
kcode spec:check
kcode spec:check --json > conformance.json
```

### Agent integration

| Command | Behavior |
|---|---|
| `agent:skill` | Print the Agent Skill (`SKILL.md`) that teaches an AI agent to use `kcode`; it writes no file. See [AI agents](AI-AGENTS.md). |
| `adoption:review` (since 1.9.0) | Print blind adoption tasks or compare submitted evidence. See [Adoption review](ADOPTION-REVIEW.md). |
| `mcp` | Serve the safe commands to AI agents over the Model Context Protocol, on standard input and output, until the client closes standard input. See [AI agents](AI-AGENTS.md#mcp-server). |

### Security

| Command | Behavior |
|---|---|
| `security` | `composer audit` of the project. Use `--json` for a tool report (since 2.0.0). JSON maps Composer statuses 1–3 to findings and other nonzero statuses to incomplete. Plain mode preserves Composer status for assure. |
| `security:doctor` | Report the startup trust mode; reads no project and runs no check. `--help` does not list it. |
| `security:sca` | [Pinned Composer audit](#pinned-composer-audit) of a lock. |
| `security:scan` | [Unified security scan](#unified-security-scan) with the configured providers. |
| `security:image` | [Container image scan](#container-image-scan), opt-in. |
| `security:dast` | [Authorized application scan](#authorized-application-scan), opt-in. |
| `security:dependencies` | [Dependency review](#dependency-inventory-and-review) by scope. |
| `security:release` | [Release admission](#release-admission) of a built artifact. |
| `assure` | [Unified assurance run](#unified-assurance-run) of the controls a profile selects. |

## JSON output

`kcode --help --json` prints the command list as one JSON document: `schema_version`, `name`,
`version`, the global `options` and, for each command, its `name`, `description`, whether it prepares
the `toolchain` or the `container`, and whether it supports `json` output. It reads no project.

`quality`, `test`, `analyse`, `cs:fix` and `rector` accept `--json`. They then print one JSON document
and nothing else on standard output: their own messages, and the output of an installation of the
toolchain, go to standard error. The exit code is the one the command returns without the flag, and
the other arguments go to the tools as before. When the toolchain cannot be prepared, no document is
printed.

`complexity --json` and `config:providers --json` (since 1.16.0) use the same quality-tool report. Their check exit statuses are 0 (passed), 1 (findings), and 2 (incomplete); preparation or script workspace failure also produces an incomplete report.

`spec:check --json` (since 1.6.0) prints `schema_version`, `command`, the `specification` it checks
against (`repository`, `revision`, `version`, `status`, `arfa`), the `status` and `exit_code` of the
result, and `checks`: for each, its `check`, `status` (`passed`, `warning`, `failed` or `incomplete`)
and `message`. It prepares no toolchain, so a project it cannot read still gives a document, with an
incomplete result.

`perf:audit --json` and `perf:cachegrind --json` (since 1.7.0) print the performance evidence that
[SPEC-015](spec/SPEC-015-performance-audit-and-evidence.md) defines, and `docs:examples:run --json`
(since 1.6.0) prints each example with its file, line, status and output. `kcode --help --json` says which commands accept
`--json`.

```bash
kcode quality --json > quality.json
kcode test --json --filter=testExample
```

| Field | Content |
|---|---|
| `schema_version` | `1.0` |
| `command` | The command that ran |
| `passed` | `true` when the exit code is 0 |
| `exit_code` | The exit code of the command |
| `total_seconds` | The time the tools took |
| `tools` | One entry per tool, in the order of the run, then the tools that did not run: `tool`, `status` (`passed`, `failed` or `skipped`), `exit_code` (`null` when skipped), `seconds` and `output`, which says why a step does not apply and is empty for a tool that is not installed; otherwise the standard output and error of the tool without terminal colour codes |

## Startup trust mode

By default `kcode` loads the project's Composer autoloader and `devkit.php`,
so it executes code from the checkout. Untrusted mode refuses that. Use it with
a launcher and a PHP runtime verified independently of the checkout:

```bash
kcode --untrusted security:doctor
KCODE_UNTRUSTED=1 kcode security:doctor
```

Either opt-in is enough. In untrusted mode `kcode` loads neither the
autoloader nor `devkit.php`, and refuses with exit 2 every command except the
exact `security:doctor`, including help, version, Docker commands and commands
that only read. `security:doctor` reports the mode and inspects no project.
`--untrusted` is recognized anywhere before a literal `--`. `KCODE_UNTRUSTED`
accepts `1`, `0` or an empty value, and any other value is refused with exit
2. Without an opt-in, `kcode` starts in the trusted mode it always had; it
never infers the mode on its own. `KCODE_NO_PROVISION` is not a trust boundary.
Never execute a launcher supplied by the untrusted checkout itself.

## Documentation commands

The `docs:*` commands run on the host, print JSON and are not part of
`kcode quality`. [Documentation sources and verification](DOCUMENTATION.md)
describes their inputs, outputs and exit statuses. One of them,
`docs:examples:run` (since 1.6.0), runs the project's code as `kcode test` does:
inside the project container in Docker mode, with a report for a person or,
with `--json`, one JSON document ([ADR-025](adr/ADR-025-documentation-examples-run.md)).

| Command | Behavior |
|---|---|
| `docs:discover` | Inventory the documentation sources with their SHA-256. |
| `docs:verify` | Check the minimum documentation structure. |
| `docs:lint` | Check the supported Markdown structure and the local links. |
| `docs:provenance` | Compare the inventoried bytes with Git `HEAD`. |
| `docs:extract` | Index named PHP types and their declared methods without loading the code. |
| `docs:examples` | Index the PHP examples and their parse status without running them. |
| `docs:coverage [--min=0..100]` | Measure PHPDoc presence on direct API candidates. |
| `docs:examples:verify [--require-complete]` | Check the tokenizer syntax of the examples without running them. |
| `docs:examples:run [--timeout=1..300] [--json]` | Run the PHP examples of the README, of `docs/` (decision records excepted) and of the docblocks of `src/`, each in a fresh process after the autoloader and `tests/Documentation/prelude.php`, with assertions on; exit 0 passed, 1 failed, 2 incomplete. |
| `docs:references` | Check bounded Markdown anchors. |
| `docs:quality [--min=0..100] [--require-complete] [--provenance]` | Aggregate the documentation gates. |
| `docs:architecture [--forbid=SourceNamespace:TargetNamespace]` | Index declaration dependencies, coupling and cycles, with namespace metrics; `--forbid` rejects a dependency from one namespace prefix to another. |
| `docs:traceability [--require-manifest]` | Verify the explicit links from documents to sources and symbols. |
| `docs:traceability:coverage [--strict]` | Measure the explicit implementation and verification links. |
| `docs:evidence:verify [--strict]` | Verify pinned evidence digests. |
| `docs:export [--provenance] [--release=<tag>]` | Export versioned knowledge JSON with section digests; `--release` verifies a local release tag and exports with provenance. |
| `docs:export:verify [--publication] <file>` | Check an exported artifact without executing source code. |
| `docs:federate [--publication] <file>...` | Build a cross-component index from admitted artifacts. |
| `docs:portal [--preview] <file>...` | Project admitted exports into a versioned portal route and search catalog; without `--preview` it requires release admission. |
| `docs:portal:content [--preview] <file>` | Verify the local source inventory and hydrate the portal page payloads. |

Redirect the output of `docs:export` to a path outside the inventoried
sources.

## Explicit JSON and incomplete checks (since 2.0.0)

Documentation commands that already print a JSON report accept `--json` without changing that report. When invalid input prevents these commands or `security:sca --json` from producing their native report, the explicit JSON mode emits a tool report with `exit_code: 2` and writes diagnostics to standard error. Never admit this error report as scanner evidence.

## Pinned Composer audit

```bash
kcode --no-docker security:sca --json \
  --composer=/usr/local/bin/composer --composer-version=2.11.3 --composer-sha256=<sha256> \
  --composer-home=/var/lib/kcode/composer-home \
  --revision="$(git rev-parse HEAD)" --source-sha256="$(sha256sum composer.lock | cut -d' ' -f1)" --state=clean
```

Audits `composer.lock` with a Composer executable you approved (stable 2.x, 2.8.0 or newer) and prints
canonical evidence JSON. Without `--json` the command prints a human-readable outcome (since 2.0.0). The other options shown are required. `--scope=toolchain` audits `.kcode/composer.lock`
instead, as a separate provider. Exit 0: complete, no finding. Exit 1: complete, with advisories or
abandoned packages. Exit 2: incomplete or refused. It runs on a trusted Linux host only and needs a
dedicated Composer home and access to the advisory source. It does not replace `kcode security`.
See the [Composer security provider](security/COMPOSER-PROVIDER.md) for requirements, refusals and limits.

## Unified security scan

```bash
kcode --no-docker security:scan \
  --config=/etc/kcode/security.json --config-sha256=<sha256> \
  --policy=/etc/kcode/policy.json --policy-sha256=<sha256> \
  --revision="$(git rev-parse HEAD)" --source-sha256=<sha256> --state=clean \
  [--only=<provider>[,<provider>...]] [--json=<file>] [--sarif=<file>]
```

Runs the providers an owner configuration names (`composer-audit`, `composer-audit-toolchain`,
`psalm-taint`, `gitleaks`, `semgrep`, and `semgrep-config` for `composer.json`, GitHub Actions
workflows, Dockerfiles and PHP ini files), each with an executable pinned by path and SHA-256, and applies
the owner policy. It prints a summary and can write canonical evidence JSON and SARIF 2.1.0. Exit 0:
every required provider completed and no finding blocks. Exit 1: every selected provider completed and
findings block. Exit 2: a provider is missing or did not complete, or the input is invalid. Gitleaks and
Semgrep are optional installs; Devkit installs no tool. It runs on a trusted Linux host only and is not
part of `kcode quality`. It does not replace `kcode security`, `kcode secret:scan` or `kcode sbom`.
See the [unified security scan](security/SECURITY-SCAN.md) for the documents, providers and limits.

## Container image scan

```bash
kcode --no-docker security:image \
  (--image=<repository>@sha256:<digest> | --archive=<file>) \
  --trivy=/opt/trivy/trivy --trivy-version=0.77.0 --trivy-sha256=<sha256> \
  --trivy-cache=/var/lib/kcode/trivy-cache \
  --policy=/etc/kcode/policy.json --policy-sha256=<sha256> \
  --revision="$(git rev-parse HEAD)" --state=clean [--json=<file>] [--sarif=<file>]
```

Scans one explicitly selected container image for known vulnerabilities with a Trivy executable pinned
by path and SHA-256 (stable 0.x, 0.71.1 or newer) and applies the owner policy. The image is a registry
reference pinned by digest, read from its registry without credentials, or an archive in the
`docker save` format; no Docker, containerd or Podman is used, and a tag is refused. The evidence is
bound to the image digest or to the SHA-256 of the archive. Exit 0: the scan completed and no finding
blocks. Exit 1: the scan completed and findings block. Exit 2: the scan is incomplete, Trivy is
unavailable or the input is invalid. The command is opt-in: no other command scans an image, Devkit
installs no scanner, and a project without an image needs none. It runs on a trusted Linux host only.
See [opt-in advanced checks](security/ADVANCED-CHECKS.md) for the requirements, the findings and the
limits.

## Authorized application scan

```bash
kcode --no-docker security:dast --target=http://127.0.0.1:<port> \
  --authorization=/etc/kcode/active-scan.json --authorization-sha256=<sha256> \
  --zap=/opt/zap/ZAP_2.17.1/zap.sh --zap-version=2.17.1 --zap-sha256=<sha256> \
  --policy=/etc/kcode/policy.json --policy-sha256=<sha256> \
  --revision="$(git rev-parse HEAD)" --state=clean \
  [--java-home=<dir>] [--max-seconds=<1-300>] [--json=<file>] [--sarif=<file>]
```

Attacks one running application with a ZAP release pinned by path and SHA-256 (stable 2.x, 2.17.1 or
newer, with Java 17 or newer) and applies the owner policy to what ZAP reports. This is an active scan:
ZAP crawls the application, submits its forms and sends attack requests, so the target must be a
disposable copy without real data, isolated by you. The target is an origin of the loopback interface
over plain HTTP on a port from 1024 to 65535, and an owner authorization document, admitted by its
SHA-256, must list it; any other target is refused before ZAP starts. Devkit starts neither the
application nor any isolation. The scan is limited to 300 seconds, and a result that names any other
site is discarded. Exit 0: the scan completed and no finding blocks. Exit 1: the scan completed and
findings block. Exit 2: the scan is incomplete, ZAP is unavailable, the target is not authorized or
the input is invalid. The command is opt-in: no other command sends a request to an application,
Devkit installs neither ZAP nor Java, and a project without an HTTP interface needs none. It runs on a
trusted Linux host only. See
[opt-in advanced checks](security/ADVANCED-CHECKS.md#authorized-application-scan-kcode-securitydast)
for the risks, the requirements, the findings and the limits.

## Dependency inventory and review

```bash
COMPOSER_ROOT_VERSION=1.4.0 kcode sbom sbom.cdx.json
kcode security:dependencies --sbom=sbom.cdx.json [--evidence=evidence.json] [--json=review.json]
```

`kcode sbom` writes a CycloneDX 1.5 document from the Composer locks: every locked package with its
scope (runtime, development, toolchain), the dependency graph the locks resolve and the requirements
no locked package satisfies. `kcode security:dependencies` reads that document and, optionally, the
evidence JSON of `security:scan` or `security:sca`, and reviews the packages by scope: the licenses
each one declares and the dependency-audit findings recorded for it. A missing or unidentified license
is reported as such, never as acceptable. Exit 0: the review was produced. Exit 2: an input was not
admitted or the evidence does not belong to the SBOM. The command runs no tool and does not decide
whether findings block; `security:scan` does. See [supply chain](security/SUPPLY-CHAIN.md) for the
document content and the limits.

## Release admission

```bash
kcode security:release \
  --artifact=kcode.phar --checksum=kcode.phar.sha256 --provenance=kcode.phar.sigstore.json \
  --gh=/opt/gh/bin/gh --gh-sha256=<sha256> \
  --repository=<owner>/<name> --revision="$(git rev-parse HEAD)" --ref=refs/heads/main \
  --workflow=.github/workflows/ci.yml \
  --sbom=sbom.cdx.json --evidence=evidence.json --evidence-sha256=<sha256> \
  --config=/etc/kcode/security.json --config-sha256=<sha256> \
  --policy=/etc/kcode/policy.json --policy-sha256=<sha256> [--json=<file>]
```

Decides whether a built artifact may be released as the build of an expected source revision. Five
controls give one result: the artifact matches its `sha256sum` checksum; its GitHub artifact
attestation verifies against the Sigstore trust roots and names the repository, revision, ref and
workflow, on a GitHub-hosted runner; the `security:scan` evidence of that revision verifies, holds no
blocking finding and holds the completed dependency audits; the SBOM has no unresolved requirement and
agrees with the evidence; the licenses are reported. Exit 0: admitted. Exit 1: rejected, every control
was evaluated and at least one failed. Exit 2: incomplete, a control could not be evaluated, or the
input is invalid. The attestation is verified by a GitHub CLI pinned by path and SHA-256 (validated
with 2.106.1); Devkit holds no key and no trust root, signs nothing, publishes nothing and uses no
GitHub token. Linux host only, with HTTPS access to the Sigstore trust-root repositories. See
[supply chain](security/SUPPLY-CHAIN.md#release-admission-kcode-securityrelease) for the controls, the
reasons and the limits.

## Unified assurance run

```bash
kcode assure --plan
kcode assure --plan --json
kcode assure --profile=fast
kcode assure
kcode assure --evidence=build/assurance \
  --revision="$(git rev-parse HEAD)" \
  --source-sha256="$(git archive --format=tar HEAD | sha256sum | cut -d' ' -f1)" --state=clean \
  [--security-config=<file> --security-config-sha256=<sha256> \
   --security-policy=<file> --security-policy-sha256=<sha256>]
kcode assure --verify=build/assurance --sha256=<sha256> \
  --revision=<commit> --source-sha256=<sha256> --state=clean [the four --security options]
```

Runs the controls a profile selects and gives one result. A control is an existing `kcode` command,
started by the same launcher and judged by its exit status: `assure` adds no check of its own, and
each of those commands stays available and unchanged on its own. `--plan` prints the controls that
would run, with their commands, and runs nothing. Options are given once, as `--name=value`.

Add `--json` to any mode for one versioned console report on stdout, with diagnostics on stderr.
The report gives the mode, exit status, selected controls and their actual results, the decision
when established, and the summary digest when recorded. A plan uses outcome `planned`, not
`passed`; `verified` is null except in verification mode. This console report is not the
independently verifiable `assurance.json` evidence and contains no raw tool output.

| Control | Command | Category | Findings status | `fast` | `standard` |
|---|---|---|---|---|---|
| `style` | `kcode cs:fix --check` | quality | 4, 8, 12 | required | required |
| `static-analysis` | `kcode analyse` | quality | 1, 2 | required | required |
| `tests` | `kcode test` | quality | 1, 2 | — | required |
| `mutation` | `kcode run infection` | quality | 1 | — | — |
| `complexity` | `kcode complexity` | complexity | 1 | — | — |
| `performance` | `kcode perf:audit --json` | performance | 1 | — | — |
| `architecture` | `kcode docs:architecture` | architecture | 1 | — | — |
| `documentation` | `kcode docs:export` | documentation | 1 | — | — |
| `dependencies` | `kcode security` | security | 1, 2, 3 | — | required |
| `secrets` | `kcode secret:scan` | security | 1 | — | — |
| `security-scan` | `kcode security:scan` | security | 1 | — | optional |

There are two profiles, `fast` and `standard`; without `--profile` the run uses the one `devkit.php`
names, or `standard`. A project adds, changes or removes controls per profile in `devkit.php`: see
[assurance profiles](CONFIGURATION.md#assurance-profiles). The controls run in the order
of the table, and each one runs even when an earlier one failed. No profile and no project setting
makes `assure` start `security:image` or `security:dast`.

| Status | Meaning | Reason |
|---|---|---|
| `passed` | The command ended with exit status 0. | `completed` |
| `failed` | The command ended with a status it uses for findings. | `findings` |
| `unavailable` | The control cannot run here. | `tool-not-installed`: a tool of the control is not in the toolchain, or its command ended with status 127. `inputs-not-supplied`: `security-scan` without the declared source and the four `--security` options. |
| `error` | The command ended with any other status, or left no admissible report. | `unexpected-exit-status`, `report-not-admitted`, `report-not-written` |

The result is `passed` (exit 0) when every control passed or is optional and unavailable, `failed`
(exit 1) when every control completed and at least one reported findings, and `incomplete` (exit 2)
when a control ended in an error or a required control is unavailable. Exit 2 is also given for
invalid arguments, for settings in `devkit.php` that are not accepted, when the toolchain cannot be
prepared and when a summary cannot be recorded or does not verify. An optional control that runs
counts like any other. The output of a control is printed below its line only when the control did
not pass.

`static-analysis` needs both PHPStan and Psalm: when one is not installed the control is
`unavailable`, while `kcode analyse` on its own skips the missing tool. `security-scan` needs the
source the run is declared for (`--revision`, `--source-sha256`, `--state`) and the owner documents of
[`security:scan`](security/SECURITY-SCAN.md) with their SHA-256; `assure` passes them on unchanged.
With `--docker`, each tool command runs through the container as it does on its own; `architecture`,
`documentation` and `security-scan` always run on the host, and `security-scan` on Linux only.

`--evidence` writes `assurance.json` and the reports of the controls into an existing directory, and
`--verify` checks such a directory against a digest and a source obtained apart from it: see the
[assurance summary](EVIDENCE.md#assurance-summary). The
[adoption guide](ADOPTION.md#unified-assurance-workflow) holds the procedure, the required
and optional tools and the limits.
