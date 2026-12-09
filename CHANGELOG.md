# Changelog

All notable changes to **KaririCode Devkit** are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [Unreleased]

### Security

- Add `kcode assure` (P5.1–P5.4): one run of the engineering controls a profile selects, each of them an existing `kcode` command started by the same launcher and judged by its exit status. Two profiles: `fast` (style and static analysis) and `standard` (adds tests and the dependency audit, and the security scan as an optional control). A project adds, changes or removes controls per profile under `assurance` in `devkit.php`, also `mutation`, `complexity`, `architecture`, `documentation` and `secrets`, and `--plan` prints the effective plan without running anything. The result is `passed` (exit 0), `failed` (exit 1, findings) or `incomplete` (exit 2, a control did not complete or a required control is unavailable); an optional control that is unavailable is shown and does not block. `--evidence` writes the versioned summary `assurance.json` ([schema](docs/schema/assurance-summary-1.0.schema.json)) with the declared source, the effective policy, the status of every control, the tool versions and the SHA-256 of the reports the controls leave beside it: scan evidence and SARIF, architecture report, knowledge export. The summary repeats no tool output. `--verify` checks such a directory against a digest and a source obtained apart from it, including the scan evidence under the owner documents and the knowledge export, and repeats the decision; a run records no summary that this check refuses. No profile starts `security:image` or `security:dast`, and `quality`, `security`, `secret:scan`, `sbom` and the other commands are unchanged. Validated on a standalone library and a Symfony 7.4 application through the source launcher, the PHAR and, for the library, the DevKit container: see the [adoption guide](docs/ADOPTION.md#unified-assurance-workflow-unreleased). The revision and the source digest are declared by the caller, and digests are consistency checks, not signatures.

- Add `kcode security:dast` (P3.3): an opt-in active scan of one explicitly selected and authorized application with a ZAP release pinned by path and SHA-256 (stable 2.x, 2.17.1 or newer, run with Java 17 or newer). The target is an origin of the loopback interface over plain HTTP on a port from 1024 to 65535, and an owner authorization document, admitted by its SHA-256 ([schema](docs/schema/active-scan-authorization-1.0.schema.json)), must list it; a host name, another address, TLS, a path and a target the document does not list are refused before ZAP is started. DevKit starts neither the application nor any isolation, and no other command sends a request to an application. ZAP runs once, without a browser, limited to at most 300 seconds, with its proxy and its callback receiver on the loopback interface, its API off and its files in a private directory that is removed afterwards; the scope is the exact origin, and a report that names any other site or request is discarded. Findings are normalized as `control` findings with the request method, the path, the input name, the reference of the ZAP alert, its risk as the severity, its confidence and its CWE, under the owner policy, with a summary, evidence JSON bound to the SHA-256 of the origin, and SARIF 2.1.0; no alert text, attack or response is exported. An unavailable launcher, a stopped scan, a failed plan, a target that does not answer and a report that is missing, empty or too large to list are an incomplete scan (exit 2), never a pass. See [opt-in advanced checks](docs/security/ADVANCED-CHECKS.md#authorized-application-scan-kcode-securitydast).

- Add `kcode security:image` (P3.2): an opt-in vulnerability scan of one explicitly selected container image with a Trivy executable pinned by path and SHA-256 (stable 0.x, 0.71.1 or newer). The image is a registry reference pinned by digest, read from its registry without credentials, or an archive in the `docker save` format; no Docker, containerd or Podman is used and a tag is refused. Findings are normalized in the `infrastructure` category with the package, its installed version and the vulnerability identifier, under the owner policy, with a summary, evidence JSON bound to the image digest or to the SHA-256 of the archive, and SARIF 2.1.0. A distribution release at its end of service life is a blocking finding. An unavailable executable, a failed scan, an image without a package inventory, a report for another image and a report too large to list are an incomplete scan (exit 2), never a pass. No advisory text and nothing Trivy prints is exported. No other command scans an image, and DevKit installs no scanner. See `docs/security/ADVANCED-CHECKS.md`.

- Add the `semgrep-config` provider to `kcode security:scan` (P3.1): configuration checks with the Semgrep release the `semgrep` provider already uses and twelve rules shipped in `resources/security/semgrep-config.yaml`. It reads the root `composer.json`, the GitHub Actions workflows, the Dockerfiles and the PHP ini files of the project, outside `vendor/`, `node_modules/`, `.git/` and `.kcode/`, and reports: a run step that expands untrusted GitHub context, a `pull_request_target` workflow that checks out the pull request, an action of another owner not pinned to a commit, `write-all` token permissions; a download piped into a shell or PHP, a base image without tag or with `latest`, a last `USER` that is root; `allow_url_include`, a session identifier in the URL and `display_errors` switched on; Composer transport security switched off and every plugin allowed. Findings have the category `configuration`, with file, line, severity and CWE. A workflow or Dockerfile that Semgrep cannot parse and a configuration file with an unsupported name make the scan incomplete, never clean. The provider is opt-in like every other: it runs when the owner configuration names it, and it needs no Docker and no network access.

- A `composer.json` that is not valid JSON now stops every `kcode` command with a message instead of an uncaught exception.

- Add `kcode security:release` (P2.3, P2.4): the release admission of a built artifact as the build of an expected source revision. Five controls give one result. `artifact-integrity`: the artifact matches the one entry of its `sha256sum` checksum file. `provenance`: its GitHub artifact attestation (SLSA build provenance in a Sigstore bundle) verifies against the Sigstore trust roots and names the expected repository, revision, ref and workflow, on a GitHub-hosted runner. `security-scan`: the `security:scan` evidence of that revision verifies under the owner documents, holds no blocking finding and holds a completed dependency audit for each lock. `dependency-inventory`: the SBOM has no unresolved requirement and agrees with the evidence. `license-review`: reported, never judged. Exit 0 admitted; 1 rejected, when every control was evaluated and at least one failed; 2 incomplete, when a control could not be evaluated or the input is invalid. A missing or unverifiable input is never an admission. Each control that did not pass comes with one fixed remediation sentence; `--json` writes the report (schema `docs/schema/release-admission-1.0.schema.json`). The attestation is verified by a GitHub CLI pinned by path and SHA-256 (validated with 2.106.1), which fetches the trust roots Sigstore and GitHub publish. DevKit holds no key, no certificate authority and no trust root, signs nothing, publishes nothing, uses no GitHub token and claims no SLSA level. Linux host only; GitHub-hosted runners and workflows of the same repository only.

- Attest release candidates. CI attests the PHAR candidate of every main revision with `actions/attest` in a job that holds the signing permissions and runs no project code, and a read-only job checks that `security:release` admits it and holds it back when it is modified, when another revision is expected and when its evidence is missing. Nothing is published. The release workflow attests the release PHAR the same way, verifies the attestation with `gh attestation verify` before it creates the release, and publishes the bundle as the asset `kcode.phar.sigstore.json`. The release path has not run yet: it runs with the next release.

- Add `kcode security:dependencies` (P2.2): a dependency and license review from the SBOM of `kcode sbom` and, optionally, the evidence JSON of `security:scan` or `security:sca`. It reports the packages of each scope (runtime, development, toolchain), whether each declares SPDX license identifiers, other license text or no license, and the dependency-audit findings recorded for each package, attributed to the lock that audit covers. A scope whose audit is absent or did not complete is shown as such, not as free of findings, and missing license data is never counted as acceptable. Prints a summary and writes JSON (`--json`, schema `docs/schema/dependency-review-1.0.schema.json`). Exit 0 when the review was produced, 2 when an input is not admitted or the evidence holds findings for packages the SBOM does not list. It runs no tool, takes no blocking decision and makes no statement of license compliance.

- Extend `kcode sbom` (P2.1). The CycloneDX 1.5 document now states the dependency graph the locks resolve (`dependencies`), the scope of every package (`kariricode:devkit:scope`: runtime, development, toolchain), the exact source and dist references, the requirements no locked package satisfies (`kariricode:devkit:unresolvedRequirement` and an `incomplete` composition) and whether the toolchain was inventoried (`kariricode:devkit:toolchain`). Corrections to the earlier output, which the official schema rejected for some projects: a declared license is an `id` only when it is an SPDX identifier of the CycloneDX 1.5 list and a `name` otherwise; package URLs are lowercase with a percent-encoded version; a hash is written only for a well-formed dist SHA-1; a project without a package name is named after its directory; a locked package without a usable name or version stops the command. The printed summary line has a new format. CI validates the output against the official schema, pinned by SHA-256.

- Add `kcode security:scan` (P1.3–P1.6): one run of the providers an owner configuration names, each with an executable pinned by path and SHA-256, under an owner policy. Prints a readable summary and writes canonical evidence JSON (`--json`) and SARIF 2.1.0 (`--sarif`). Exit 0 when every required provider completed and no finding blocks, 1 when findings block, 2 when a provider is missing or did not complete or the input is invalid. `--only` runs a subset; a required provider that is left out makes the result incomplete. New providers: `psalm-taint` (Psalm 6 taint analysis with a generated configuration), `gitleaks` (Gitleaks 8.25.0 or newer, fully redacted, own configuration) and `semgrep` (Semgrep 1.188.0 or newer with eight PHP rules shipped in `resources/security/semgrep-php.yaml`). Suppression the scanned project controls is switched off or the project is refused: `.gitleaksignore`, `gitleaks:allow`, `nosemgrep`, `.semgrepignore` and `@psalm-suppress` of taint issues do not hide findings. No tool message, matched code or secret is printed or stored. DevKit installs none of the tools; Gitleaks and Semgrep are optional installs. Host only. Legacy `kcode security`, `kcode secret:scan` and `kcode sbom` are unchanged.

- Add the toolchain scope to `kcode security:sca` (P1.2): `--scope=toolchain` audits `.kcode/composer.lock` and reports it as the separate `composer-audit-toolchain` provider. A missing toolchain lock is an incomplete audit, not a pass.

- Add a labeled detection corpus and a real-tool regression for the unified scan (P1.7), run in the existing PHAR job for the source launcher and the PHAR with Gitleaks pinned by SHA-256 and Semgrep installed with `pip --require-hashes`. Observed precision, recall, blind spots, versions and timings are recorded in `docs/security/SECURITY-REGRESSION.md`; they describe that corpus only.

- Add `kcode security:sca` (P1.1): audit `composer.lock` with a pinned Composer executable through the trusted-host security orchestrator and print canonical evidence. Advisories and abandoned packages are findings (exit 1); an unavailable tool, a tool failure, missing advisory access or an unsupported report is an incomplete audit (exit 2), never a pass. Supports stable Composer 2.8.0 and newer 2.x, with the exit status checked per release. Refuses projects that set `config.audit` or `config.policy` or that disable packagist.org. Legacy `kcode security` is unchanged.

- Retain the essential trusted-host security foundation and add cooperative direct-child cancellation with four integration checks. Exclude unmerged experimental crypto, Git reconstruction, tool-store and cgroup infrastructure; prioritize real scanner adapters. No new dependencies or workflows.

- Integrate the draft trusted-host security orchestrator and digest-anchored owner document loader. Add dependency-free orchestration regression and address CI-reported type and style diagnostics. No real scanner or untrusted execution support yet.

- Add coordinated vulnerability disclosure policy and a dependency-free synthetic security integration preflight to the existing CI quality job. Operational disclosure setup, actual CI and full P0 closure remain pending.

- Pin CI and Code Quality actions, restrict credentials and job permissions, bound CI runs, audit resolved toolchain dependencies, and strengthen release artifact admission with candidate-produced digests and repeated gate checks. Remove obsolete release-only documentation branch cleanup. Full CI and repository-policy verification remain pending.

- Add canonical security evidence, scope derived from declared source/run context and owner policy/configuration, and independent digest verification with policy recomputation. No authentication, trusted source measurement or CLI integration yet.

- Add fail-closed policy evaluation over normalized reports, required providers, declared pins, scope consistency and an explicit severity threshold. Unknown severity and incomplete reports block. No scanner or CLI integration, trusted loading or exceptions yet.

- Add immutable normalized security finding metadata, structural JSON Schema, deterministic provider-scoped fingerprints and exact-record normalization; preserve conflicting observations and keep policy decisions separate. Provider adapters and evidence integration remain pending.

- Add strict immutable declarative security configuration and JSON Schema for caller-trusted provider pins and execution budgets. Reject duplicate keys and unknown fields; no automatic loading, merging or CLI integration.

- Add explicit pinned executable integrity admission for future Linux security providers, with no PATH fallback or implicit installation; preserve separate operational results and legacy commands. Publisher authentication and secure provisioning remain pending.

- Introduce a separate Linux host bounded provider execution primitive with explicit environment, monotonic deadline, combined output budget and operational outcomes. Existing CLI execution is unchanged; provider integration and OS-level resource containment remain pending.

- Add opt-in pre-autoload untrusted refusal mode and informational security:doctor; no project checks are executed in that mode, and legacy trusted behavior remains the default.

- Clarify legacy Composer audit failures without incorrectly asserting that vulnerabilities were detected.
- Harden the heuristic secret scanner against regex errors and control characters in diagnostic paths; stabilize finding order and expand regression fixtures.
- Document the proposed evidence-driven security foundation, research protocol and assurance roadmap; advanced providers and security policies are not yet implemented.

### Changed

- Introduce framework-independent adoption through explicit `auto_provision`, `devkit.php`, `devkit.lock` or `.kcode/`, plus independently selectable generic and KaririCode quality profiles. Keep legacy vendor-prefix behavior temporarily for compatibility. Generic defaults no longer exclude `src/Contract` or force a PHP 8.4 migration. Review existing external-project gates or explicitly select the historical profile.
- Document independent consumers and source-driven knowledge artifacts with Mermaid diagrams. Keep publication, branding and repository discovery downstream.

### Added

- Add bounded raster asset hydration and source-scoped multilingual navigation and Markdown reference mapping in the portal reference.

- Add verified portal page hydration with Markdown bytes, public API member projection and engineering report views.

- Add `docs:portal` for release-admitted or explicit preview portal catalogs, version-scoped routes, source identities, API candidate navigation and search metadata.

- Add namespace distance, federated component graph, explicit traceability coverage and pinned evidence integrity gates.

- Add release-bound knowledge exports, independent integrity/admission checks and explicit multi-component federation with unique symbol ownership resolution.

- Add `docs:export` canonical knowledge envelope with independently versioned sections, deterministic content digests, gate diagnostics and optional Git provenance.

- Add `docs:traceability` for explicit specification, decision, contract, test and evidence links with source hashes and unresolved-link diagnostics.

- Add `docs:architecture` declaration and namespace dependency graphs, coupling, strongly connected components, bounded instability/abstractness metrics and opt-in namespace boundary rules.

- Host-only `docs:discover` and `docs:verify` commands for deterministic documentation source inventories and minimum structural checks, with SHA-256 content hashes. These commands do not certify documentation accuracy or execute examples.
- Add independent `docs:lint` and `docs:provenance` gates for bounded Markdown checks and Git blob identity verification.
- Add `docs:extract` and `docs:examples` for named PHP declaration and example inventories, with source locations and hashes. Example parsing does not execute code.
- Extend `docs:extract` schema to 1.1 with directly declared methods, visibility, raw signatures, attributes, PHPDoc and explicit internal markers.
- Extend `docs:extract` schema to 1.2 with structured parameter metadata, promotion modifiers, raw declared types and unevaluated defaults.
- Extend `docs:extract` schema to 1.3 with directly declared properties, constants, enum cases and raw PHP 8.4 property hook blocks.
- Extend `docs:extract` schema to 1.4 with direct inheritance, interface relationships, trait-use groups and enum backing types.
- Extend `docs:extract` schema to 1.5 with namespace-aware direct relationship names, preserving original lexical names.
- Extend `docs:extract` schema to 1.6 with native member type resolution, ordered type atoms and explicit contextual resolution boundaries.
- Extend `docs:extract` schema to 1.7 with scoped transitive type hierarchies and diagnostic handling of cycles, ambiguity and external targets.
- Extend `docs:extract` schema to 1.8 with conservative inherited and unadapted trait method selection, source provenance and explicit composition diagnostics.
- Extend `docs:extract` schema to 1.9 with bounded trait precedence, aliases, visibility changes and original method identity.
- Extend `docs:extract` schema to 1.10 with final trait flags, final override diagnostics, bounded property/constant selection and direct API candidate PHPDoc-presence counts.
- Extend `docs:extract` schema to 1.11 with property hook headers, PHPDoc tag inventories and bounded visibility/static override diagnostics.
- Add opt-in `docs:coverage` and `docs:examples:verify` gates with configurable thresholds and fragment policy.
- Add bounded Markdown anchor checks and unified opt-in documentation quality policy.

---

## [1.3.1] — 2026-12-01

### Fixed

- Recognize Infection 0.35.10's zero-valued unknown initial mutation count during streaming generation. Final generated, evaluated and completed identities, report totals and outcome counters must still agree. Reject invalid count types and incorrect known counts.
- Add regression contracts for streamed counts, incomplete evidence and invalid declarations. Mutation orchestration remains diagnostic only.

---

## [1.3.0] — 2026-12-01

### Added

- Shared PHP commands for complexity, credential scanning, CycloneDX SBOM and trusted PHPUnit coverage export.
- Host Python evidence analysis, regression diagnostics and experimental mutation orchestration, including immutable source partitions, nonblocking aggregation, reference comparison and measured runtime profiles.
- Release automation verifies the same main revision through CI and Code Quality, validates version/tag alignment, smoke-tests the PHAR and attaches a SHA-256 checksum.

### Changed

- Hardened container provisioning and bundled script execution; kept project-owned gates and acceptance thresholds independent.
- The experimental mutation adapter is diagnostic only; full mandatory mutation gates remain unchanged.

### Documentation

- Task-oriented handbook with architecture, CLI, configuration, Docker, CI, mutation, evidence, adoption, troubleshooting, build and release verification guides, Mermaid diagrams and explicit release boundaries.
- Corrected PHAR contents and binary resolution; preserved historical ADR context.

---

## [1.2.2] — 2026-11-27

The generated PHPStan config no longer stops projects that lack `src/Contract`.

### Fixed

- PHPStan exclusions are optional (`- ../src/Contract (?)`). PHPStan 2 rejects an excluded path that does not exist, so the default `exclude_dirs` stopped the analysis of every project without `src/Contract`; such projects had to set `'exclude_dirs' => []`.

---

## [1.2.1] — 2026-11-26

Root tool configs no longer override the generated ones unless the project opts in. With 1.2.0, stale root configs left in migrated components replaced the generated rules and failed `kcode quality`.

### Added

- **`devkit.php` → `root_configs`** (bool, default `false`): `true` makes a committed `phpunit.xml(.dist)`, `phpstan.neon(.dist)`, `psalm.xml(.dist)`, `.php-cs-fixer(.dist).php` or `rector.php` win over the generated file (ADR-009, amended).

### Changed

- `kcode migrate --keep-configs` also writes `'root_configs' => true` to `devkit.php`, so a KaririCode Spec V4.3.3 §31 component still keeps its gates with one command.
- `kcode init` lists the root configs in use when `root_configs` is on, instead of reporting them as redundant.
- README, ADR-009, SPEC-001/002/003 (1.2.1) updated.

### Fixed

- Root config precedence (1.2.0) applied without an opt-in: a stale `.php-cs-fixer.php` replaced the generated rules and broke `kcode quality` in kariricode/normalizer and kariricode/validator. The generated `.kcode/` configs are the default again; projects that keep root configs on purpose set `'root_configs' => true` or run `kcode migrate --keep-configs`.

---

## [1.2.0] — 2026-11-25

Components no longer carry QA dependencies or Docker files: a globally installed `kcode` provisions the toolchain on demand and runs it on the host or in one generated PHP container.

### Added

- **Container runtime (ADR-007):** `kcode init` renders `.kcode/docker/` — `Dockerfile` (`php:<version>-cli-alpine`, PCOV, Xdebug off, intl, zip, Composer 2, git), a bind-mounted `php.ini` and `compose.yaml` — from the new `devkit.php` → `docker` key (`enabled`, `php_version`, `image`, `extensions`, `packages`, `ini`, `environment`, `ports`, `services`, `service`). The project is mounted at its host path; the image is tagged `kcode-php:<php>-<Dockerfile hash>` and shared by identical settings.
- **Container commands:** `up [--build]`, `down [--volumes]`, `shell [shell]`, `exec <command>`, `ps`, `logs`.
- **`--docker` / `--no-docker`:** global options (also `KCODE_DOCKER`, `docker.enabled`) that run every tool, Composer install and audit inside the container, started on demand, as the host UID:GID, with `XDEBUG_*` forwarded.
- **On-demand provisioning (ADR-008):** inside a KaririCode component (`kariricode/*`, or any project with `devkit.php`) every toolchain command regenerates stale configs, installs a missing or stale toolchain into `.kcode/vendor/` and runs `composer install` when `vendor/autoload.php` is missing. Fingerprints live in `.kcode/state.json`; `KCODE_NO_PROVISION=1` opts out.
- **Project root location:** `kcode` works from any subdirectory; the root is the nearest `composer.json`, skipping `.kcode/`.
- **`devkit.lock`:** `kcode init --lock` pins the installed tool versions; a committed lock is installed exactly on every machine.
- **`kcode run <binary>`:** runs any toolchain binary (for example Infection or ParaTest added through `devkit.php` → `tools`).
- **`kcode clean --all`:** removes the whole `.kcode/` directory.
- **`kcode migrate`:** removes per-component Docker scaffolding (`.docker/`, `docker/`, compose files, `Dockerfile`, `.dockerignore`, the legacy `.env.example` and Docker `Makefile`), superseded QA tools (PHP_CodeSniffer, PHP Insights, Security Checker, PHPMD, phpcpd, ECS) and their configs; moves test-support libraries (Mockery, Infection, ParaTest, prophecy-phpunit, bypass-finals) to `devkit.php` → `tools`; rewrites Composer scripts that called the removed binaries into `kcode` commands. New `--keep-configs` flag keeps root tool configs.
- **Root config precedence (ADR-009):** a committed `phpunit.xml(.dist)`, `phpstan.neon(.dist)`, `psalm.xml(.dist)`, `.php-cs-fixer(.dist).php` or `rector.php` wins over the generated file, so KaririCode Spec V4.3.3 §31 components keep their gates while using the kcode toolchain.
- **`KCODE_DOCKER_BINARY`:** alternative Compose-compatible CLI (for example `podman`).
- **Integration test suite:** runs the real `bin/kcode` against throw-away projects with stand-in `docker` and `composer` binaries.

### Changed

- `Devkit::VERSION` is `1.2.0`; it still reported `1.0.0` in every 1.x release.
- composer.json rewrites keep the original indentation and keep `"require-dev": {}` as an object.
- `tools` accepts any Composer package name, not only the five tool short names.
- README, SPEC-001/002/003 (1.2.0), ADR-004 and ADR-005 amended; ADR-007, ADR-008 and ADR-009 added.

### Fixed

- `ProcessExecutor` deadlocked when a tool wrote more than one pipe buffer (64 KiB) to stderr; stdout and stderr are now drained concurrently.
- `kcode test` ran no test at all on machines without PCOV or Xdebug (coverage mode): `--no-coverage` is added automatically unless coverage is requested.
- Hints printed by `init` and `migrate` showed a literal `\033[1m` instead of bold text.
- `Makefile` quality targets pointed at a non-existent `vendor/bin/kcode`.
- PHPUnit 12.5 notices for mocks without expectations in `DevkitTest`.

---

## [1.1.4] — 2026-03-05

### Added

- **`RectorApplyRunner`:** `kcode format` and `kcode rector --fix` apply changes without the `--no-dry-run` option Rector removed.
- PHPUnit runner passes `--testdox` and `--colors=always`; the `Functional` suite is detected.

### Changed

- `MigrationService` extracted from `MigrationReport`, which became a pure value object (ARFA 1.3).
- composer.json description and keywords.

### Fixed

- Generated `phpunit.xml.dist`: `failOnWarning`/`failOnRisky` set to `false`, `restrict*` attributes removed from `<source>`, no default `src/Exception` coverage exclusion.

## [1.1.3] — 2026-03-03

### Fixed

- Generated `phpunit.xml.dist` sets `beStrictAboutCoverageMetadata="false"`, so `#[UsesClass]` works on classes that extend vendor base classes.

## [1.1.2] — 2026-03-02

### Added

- **`KcodeComposerGenerator`:** writes `.kcode/composer.json`; `kcode init` installs the tools into `.kcode/vendor/` (`Devkit::installTools()`).
- **`ComposerResolver`:** resolves the Composer binary (`COMPOSER_BINARY`, PATH, known paths).

### Changed

- Tier-1 binary resolution is `.kcode/vendor/bin/` (the PHAR-internal tier was unreachable).
- `InitCommand` receives `MigrationDetector` through its constructor.

### Fixed

- `kcode.phar` download URL in the release notes; CS-Fixer formatting; Psalm `PossiblyFalseOperand`.

## [1.0.1] — 2026-03-02

### Changed

- The release workflow builds `kcode.phar` with `bin/build-phar.php` instead of Box.

## [1.0.0] — 2026-03-02

First tagged release of the CLI toolchain. It combines the initial feature set (written 2025-12-01) and the hardening pass that preceded the tag.

### Added (initial toolchain)

- **Core:** `Devkit` orchestrator, `ProjectDetector`, `ProjectContext`, `DevkitConfig`, `ProcessExecutor`.
- **Contracts:** `ConfigGenerator` and `ToolRunner` interfaces.
- **Configuration generators:** PHPUnit, PHPStan, PHP-CS-Fixer, Rector, Psalm.
- **Tool runners:** PHPUnit, PHPStan, PHP-CS-Fixer, Rector, Psalm, Composer Audit.
- **CLI commands:** `init`, `migrate`, `test`, `analyse`, `cs:fix`, `rector`, `security`, `quality`, `format`, `clean`.
- **Migration detector:** Scans `composer.json` require-dev and project root for redundant files and cache paths. Interactive cleanup with `--dry-run` and `--no-interaction`.
- **CLI framework:** Zero-dependency `Application` router with ANSI output, argument parsing, and passthrough support.
- **Value objects:** `ToolResult`, `QualityReport`, `MigrationReport` (immutable, readonly).
- **Exception hierarchy:** `DevkitException`, `ConfigurationException`, `ToolException`.
- **Build automation:** `Makefile` with targets: `install`, `build`, `verify`, `self-test`, `quality`, `security`, `clean`, `release`.
- **CI/CD:** GitHub Actions workflows for quality checks (`ci.yml`) and automated PHAR releases (`release.yml`).
- **Binary resolution:** Three-tier strategy — PHAR → vendor → global PATH.
- **Override system:** `devkit.php` at project root with type-safe merging. Scaffold with `kcode init --config`.
- **Documentation:** README, 6 ADRs, 3 specifications, docs index.

### Added (hardening pass before the tag)

- **`bin/build-phar.php`:** Native PHP PHAR builder — compiles `kcode.phar` without `humbug/box`. Added as a workaround for a Box 4.x / PHP 8.4 incompatibility (`chdir(): Not a directory` during `endBuffering()`).
- **Test suite — `tests/Unit/Exception`:** `DevkitExceptionTest`, `ConfigurationExceptionTest`, `ToolExceptionTest`.
- **Test suite — `tests/Unit/ValueObject`:** `ToolResultTest`, `QualityReportTest`, `MigrationReportTest`.
- **Test suite — `tests/Unit/Core`:** `ProjectContextTest`, `DevkitConfigTest`.
- **Full unit test suite:** 41 tests, 81 assertions — all passing on PHP 8.4 / PHPUnit 12.4.5.

### Changed

- **`composer.json`:** `phpunit/phpunit` constraint updated from `^11.0` to `^12.0`. Composer scripts renamed to `kcode:*` prefix to avoid collision with built-in Composer commands. `infection/extension-installer: false` added to `allow-plugins` to suppress spurious warnings. The `build` script now calls `bin/build-phar.php` instead of `box compile`.
- **`Makefile`:** `build` target no longer requires `humbug/box` — uses `PHAR_BUILDER := bin/build-phar.php`. `VERSION` simplified to `git describe --tags` only (no `box.json` fallback). `check-env` shows PHAR builder status instead of Box version. `_require-box` guard replaced by `_require-phar-builder`. `install`/`install-prod` add `--no-scripts`. New `security` target. New `_require-kcode` guard on all quality targets. `distclean` no longer removes `composer.lock`. `check-env` correctly detects `vendor/bin/kcode`.
- **`.github/workflows/ci.yml`:** Added `develop` branch to push/PR triggers.
- **`.github/workflows/code-quality.yml`:** Replaced 378-line legacy workflow (PHPMD + runtime `composer require`) with a lean 160-line workflow aligned to the kcode CLI. Jobs: `dependencies → security → phpstan → cs-fixer → quality-summary`.
- **`.gitignore`:** Expanded from 8 to 42 patterns (legacy scaffold files, IDE artefacts, OS artefacts, environment files, tool caches).
- **`docs/BUILDING.md`:** Fully rewritten for `bin/build-phar.php` — removed all `humbug/box` references.
- **`phpunit.xml`:** `memory_limit` reduced from 1G to 256M. Attributes reformatted one-per-line.

### Fixed

- **`bin/kcode`:** Fatal `TypeError` when invoked via Composer scripts — `$argv` was inaccessible inside the static IIFE. Fixed by passing it as an explicit parameter (`$argv ?? []`).
- **`src/Configuration/PhpStanConfigGenerator`:** Removed `checkMissingIterableValueType` and `checkGenericClassInNonGenericObjectType` — both were removed from PHPStan 2.x core and caused `Invalid configuration` errors.
- **`src/Configuration/CsFixerConfigGenerator`:** Added `(string)` cast on `preg_replace()` return values in `exportRules()` to satisfy PHPStan level-9 type constraints.
- **`src/Core/Devkit`:** Added `false` guard on `file_get_contents()` in `appendGitignore()`. Added `@var \SplFileInfo` annotation in `removeRecursive()`.
- **`src/Core/DevkitConfig`:** Added `@var array<string, mixed>` before assigning loaded overrides. `toolVersions()` now correctly returns `array<string, string>` via `array_filter`.
- **`src/Core/MigrationDetector`:** Added `false !== $raw` guard on `file_get_contents()`. Added `@var` annotations on `json_decode()` result.
- **`src/Core/ProjectDetector`:** Added `false !== $raw` guard on `file_get_contents()`. Extracted `$psr4Source`, `$psr4Test`, `$projectName` with proper `is_array()` guards. Fixed `detectNamespace()` and `detectPhpVersion()` with nested `is_array()` / `is_string()` checks.
- **`src/Runner/*`:** Added `#[\Override]` attribute to `toolName()`, `vendorBin()`, and `defaultArguments()` across all six runners.
- **`src/ValueObject/MigrationReport`:** Added `false` guard after `file_get_contents()` and `json_encode()`. Extracted `$requireDev` with `@var` and `is_array()` guard. Fixed `removePackagesFromComposer()` to write back the updated `$requireDev` slice into `$composer` before `json_encode()`. Added `@var \SplFileInfo` in `removeRecursive()`.
- **Security:** `phpunit/phpunit` updated from 12.4.2 → 12.4.5 (fixes CVE-2026-24765, HIGH).

### Removed

- **`humbug/box`:** Removed as a build dependency. `bin/build-phar.php` replaces it.
- **Legacy scaffold files (42):** `.config/`, `.docs/`, `.make/`, `devkit/`, `docker-compose.yml`, `.env.example`, `.env.xdebug`, root-level tool configs, `build/`, `coverage/`.
- **Prototype test files (4):** Targeting removed classes `UserProfile`, `Email`, `UserId`, `UserRole`.

**Net result:** PHPStan level 9 — **0 errors** (down from 35). PHPUnit — **41 tests, 81 assertions passing**.

---

[Unreleased]: https://github.com/KaririCode-PHP/devkit/compare/v1.2.2...HEAD
[1.2.2]: https://github.com/KaririCode-PHP/devkit/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/KaririCode-PHP/devkit/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.1.4...v1.2.0
[1.1.4]: https://github.com/KaririCode-PHP/devkit/compare/v1.1.3...v1.1.4
[1.1.3]: https://github.com/KaririCode-PHP/devkit/compare/v1.1.2...v1.1.3
[1.1.2]: https://github.com/KaririCode-PHP/devkit/compare/v1.0.1...v1.1.2
[1.0.1]: https://github.com/KaririCode-PHP/devkit/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/KaririCode-PHP/devkit/releases/tag/v1.0.0

