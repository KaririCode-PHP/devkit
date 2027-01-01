# Changelog

All notable changes to **KaririCode Devkit** are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [Unreleased]

---

## [2.1.0] — 2027-01-01

`kcode security:scan` can report insecure code that 2.0.0 passed, so a pipeline that passes today can end with 1. Scan each
project once with this version before you change its pipeline, and fix what the scan names. Only the PHP rules of the
scanner changed: every command, option, setting, exit code and report format is that of 2.0.0.

### Changed

- **Semgrep reads a leading backslash.** The PHP rules read a native function or constant that carries one, such as
  `\md5($password)`, like one without it. `opengrep` did so before, and both engines now give the same findings
  ([ADR-052](docs/adr/ADR-052-scanner-rules-read-the-backslash-and-the-digest.md), issue #123).
- `kcode.php.weak-password-hash` leaves out a Pwned Passwords range query only when the password stands alone in it and the
  method uses the digest for nothing else. It reports a salted password in that query, and a digest that the method also
  stores, returns or compares with a stored one (ADR-052, issue #123).
- CI and the profiling workflow use Excimer 1.2.6 in every job. 1.2.3 aborts PHP now and then on a busy machine.

### Fixed

- `tests/branch-coverage.php` refused results when it started less than two seconds after the source was written, as right
  after a checkout. It waits for those seconds now.
- This changelog said that commands of 2.0.0 which cannot read or write a file end with 1. They end with 2, and the section
  of 2.0.0 now says so.

---

## [2.0.0] — 2027-01-01

Three changes can break a script or a project: `kcode security:sca` prints the decision unless you add `--json`, the
Composer package needs `kariricode/contract` ^3.0, and more errors end with 2 instead of 1. The first items of *Changed*
say what to do. 1.16.1 was prepared and not published: this release has its changes too. A pipeline can see what *Fixed*
lists: commands that passed although they could not read or write a file now name it, and most of them stop.

### Changed

- **`kcode security:sca` prints the decision.** Add `--json` where a script reads the canonical evidence, whose format has
  not changed ([ADR-048](docs/adr/ADR-048-cli-check-status.md)). `kcode security` and `kcode secret:scan` accept `--json`
  for a tool report.
- **`kariricode/contract` ^3.0 is required**, and Contract 2 is no longer accepted. The bundled Specification is 4.12.0.
- **Invalid arguments of a documentation command end with 2**, and so does an error that a command does not handle. They
  ended with 1.
- Preserve the documentation architecture graph while allowing Xdebug to instrument its declaration iterators. The opt-in path-coverage run also counts launcher branches through the existing PHPUnit coverage filter (ADR-049).
- CI counts the branches of `src/` with Xdebug and fails when one of its directories is under 90%. `tests/branch-coverage.php` measures one test file at a time, goes on after an interruption and compiles the source alike in every process, so results can be joined (ADR-051). The attestation of a release candidate waits for it.
- Accept explicit JSON on native documentation reports. Return a tool error document when a requested SCA or documentation report cannot be produced.
- Require both performance proofs before candidate attestation. See ADR-048 for migration and release constraints.
- Check that assessment and value types stay independent of CLI and MCP adapters. Compare analysis reports across both launchers and require reasons for the ASVS exclusions.
- Check the ASVS level 1 evidence references and correct the citations for portal routes, report validation and toolchain fingerprints. Exercise isolation between successive assessments.
- Conformance rejects direct global array access, calls to assert and inline PHPStan or Psalm suppression directives in production. CI validates the committed Composer lock.
- Inside `src/`, a result with named fields is a typed object instead of an array, and a value of a closed set is an
  enum instead of a string (§18, issue #123). A SHA-256 digest and a Git revision have a type of their own and are checked
  once, where they are read. Foreign input is typed where it is read, and dedicated encoders write the documents. The
  evidence, SARIF, fingerprints and digests are byte for byte those of 1.16.0 (ADR-042). The limits on sizes, depths and
  times are named constants.
- Each PHP type of `src/` says what it is for and is marked `@internal`
  ([ADR-045](docs/adr/ADR-045-php-types-are-internal.md)): the compatibility promise covers the command line, the
  settings and the documents. A script that loads the classes from the source gets typed results where it got arrays;
  that record names the encoders.
- Each rule that an internal exception reports has a text of its own, and exception types without a use are gone. Several
  commands return a refusal, such as that of an unknown argument, where they threw an exception. The messages that the
  commands print stay those of 1.16.0, except where the first items or *Fixed* say otherwise.
- `composer.lock` and `devkit.lock` are committed, and `devkit.php` pins the exact version of each tool, so a run of the
  gates can be repeated ([ADR-046](docs/adr/ADR-046-committed-locks.md)).
- The scripts that `kcode` bundles, the PHAR builder and the launcher meet the gate of `src/`: Psalm at `errorLevel` 1
  and the rules of `kcode perf:audit`. The scripts also keep the cognitive-complexity rule in PHPStan and the method
  budgets; the builder and the launcher have no method or named function to measure
  ([ADR-047](docs/adr/ADR-047-scripts-meet-the-gate.md)). What they print and write stays that of 1.16.0, except where
  *Fixed* says otherwise.
- CI of this repository takes minutes instead of an hour. It divides the full mutation campaign over six runners and
  starts the mutants with a lean PHP. `Full Mutation Campaign` still decides: it refuses an incomplete campaign and
  applies the unchanged thresholds to the sum of all mutants. The performance proof runs in two jobs. The PHAR smoke test
  no longer waits for the quality, mutation and Composer transport jobs; the attestation of the candidate does.

### Added

- Accept experimental architecture policies for Specification 4.12.0. Runtime plans now include A1 and ERROR-COMPLETENESS for that version. Existing 4.8.1 policies retain their original minimum.
- Add the E-102 declaration-only mutation applicability evidence operation for exactly Contract 3.0.0. It reexecutes the independent technical proof with a separately trusted DevKit checksum, retains Infection's raw nonzero exit status, and never computes an empty-denominator MSI or changes the normal mutation gate.
- The quality record of this release against Specification 4.12.0 (§29.4),
  [QD-V4120](docs/quality/QD-V4120-COMPLIANCE.md). 1.16.0 was published without one.
- `composer security` runs the security gate of §29.1 on this repository: the audit of both locks, the secret scan, the
  `fail-closed` tests and the six providers of `kcode security:scan` on the committed tree (issue #123).
- The conformance suite (§29.2) also refuses conversions to or from arrays, arrays with named fields, untyped arrays that
  one class hands to another, accessors and mutators over stored state, method and property names that contradict their
  declarations, a method that acts and answers with a success flag, exceptions built outside their named constructors or
  with a text the caller writes, two named constructors with the same text, two exceptions with one code, a failure of a
  tool or a file reported as a fault of the caller, a cast that hides a failed call, a call whose failure PHP reports
  before `kcode` does, state that changes outside the few services that keep a run or a session, inheritance deeper than
  two levels, a type without a summary or its `@internal` tag, a reference to an ADR or a specification that does not
  exist, a test that covers a class that does not exist, a §29.1 check without its Composer script, and a lock that does
  not belong to its manifest (issue #123).

### Fixed

- `kcode perf:audit` and `kcode config:providers` passed when they could not read a source file, and `kcode secret:scan`
  ended with an uncaught PHP error and 255. Each now names the file and ends with 2, incomplete.
- `kcode init` counted the configuration files that it could not write, and `init --config`, `clean` and `migrate` reported
  their changes in the same way. `init --lock` gave a wrong reason for a `devkit.lock` that it could not write, and passed.
  Each command now stops at the path and ends with 2.
- A command that generates `.kcode/` before its work, or `.kcode/docker/` to start a container, stops as well when it
  cannot write a file there; 1.16.0 printed a warning of PHP and went on with the old file, or without one. It ends with 2
  and, with `--json`, prints no document, except `assure`, `complexity` and `config:providers`, whose document says so.
- In the cases below, a file that `kcode` cannot read passed for an absent one. The command now names it and stops:
  - `devkit.lock`: a command that prepares the toolchain, such as `kcode test`, installed versions that the project does not
    pin. It ends with the status of the item above.
  - `.gitignore`: a command that generates `.kcode/` went on, and `kcode init` ended with 0. They end with 2.
  - `composer.json`: it was reported as missing.
  - `Makefile` and `.env.example`: `kcode migrate` found nothing to migrate in them, with 0, and ends with 2. `kcode init`,
    which reads them only for a hint, still ends with 0, with a warning.
  - The lock and the manifest of the toolchain, in `.kcode/`: `kcode assure --evidence` recorded no lock, or no tool, and
    passed, also when the file is larger than it reads (16 MiB and 1 MiB) and, with `KCODE_NO_PROVISION=1`, when
    `.kcode/` is closed. It records nothing and ends with 2.
  - The baseline of `kcode perf:cachegrind`, also in a closed directory: the command asked for a new one in its place.
    It ends with 2, as before.
  - A tool that the user may neither run nor read, such as `.kcode/vendor/bin/phpstan`, or one in a closed directory: it
    counted as not installed. `kcode analyse`, `quality` and `format` skipped it and passed, `test`, `cs:fix`, `rector`
    and `run` ended with 127, and all but `run` could take one from the `PATH` instead. They end with 2 and, with
    `--json`, print no document. So does `kcode security`, which looks there when Composer is not on the `PATH`.
    `kcode assure` called the controls unavailable, and passed when they were optional; it records nothing and ends
    with 2.
  - `.kcode/` itself: `kcode sbom` left the toolchain out and `kcode down` had nothing to stop, both with 0. Both end
    with 2.
- When `kcode` cannot open `.kcode/.provision.lock`, it goes on and now says that another `kcode` can provision at the same
  time.
- `kcode assure` says what stopped a run, such as the path that it cannot write, before it says that nothing is recorded.
- `kcode complexity` and `kcode sbom` printed a PHP trace, `sbom` with 255, for a source file with a syntax error, a
  baseline or a lock that they could not use, a missing toolchain and an output that they could not write. They now say
  in one line what is wrong and end with 2, as do `kcode config:providers` for an autoloader that throws and
  `kcode coverage:evidence` without its toolchain or its report.
- `kcode sbom` refuses, with 2, a manifest or a lock whose packages or requirements are neither an object nor a list, and
  names the file and the member. It took `"require": "text"` for a requirement and `"packages": null` for no package, and
  passed. It still reads `"packages-dev": null` as absent, as Composer does.
- `kcode secret:scan`, `sbom` and `coverage:evidence` end with 2, not 1, when `kcode` cannot start their script: 1 says
  that a check found something. So do `perf:audit`, `perf:cachegrind`, `perf:profile` and `docs:examples:run` when `kcode`
  cannot prepare them; they ended with 1, or with the status of Composer or Docker.
- A warning of PHP no longer goes before the message of `kcode`, or takes its place: `evidence`, `exec`, `shell`, `down`,
  `ps` and `logs` name the program that is not installed, and the `docs:*` commands name the source that they cannot read
  and the one that is a symbolic link.
- A pipe that its reader closed, as in `kcode --help | head` or `kcode secret:scan | head`, is no error for what `kcode`
  prints; it printed a notice of PHP, and `kcode complexity` ended with 2. A program that `kcode` starts, such as PHPUnit
  in `kcode run phpunit | head`, still answers for itself.
- `kcode coverage:evidence` names the file in `Could not write coverage evidence: <path>`.
- `kcode docs:examples:run` reported a failed example when it could not write the program of the example. The run is now
  incomplete, with 2.
- A text of `cs_fixer_rules` in `devkit.php` keeps its parentheses in the generated PHP-CS-Fixer configuration: a header
  such as `Copyright (c) 2026` became `Copyright (c] 2026`.
- `kcode docs:extract` failed, and `kcode docs:lint` named a wrong line, in a document with certain letters, such as the
  Cyrillic `х` and the Chinese `全`: one of their bytes was taken for the end of a line.
- The probe of `kcode perf:profile` no longer leaves six variables of its own, such as `$period`, in the global scope of
  the workload that it measures.
- The `devkit.php` that `kcode init --config` writes gives the levels that the tools accept, 0 to 10 for PHPStan and
  1 to 8 for Psalm, the current constraint of PHPUnit, and what `tools` does.
- `kcode sbom` names the version `0` when `COMPOSER_ROOT_VERSION` is `0`; it wrote `dev-main`.
- Declare the component against the Specification that it bundles. 1.16.0 declared an older one, and `kcode spec:check`
  warned about the difference.
- The CI example of `docs/CI.md` pins the PHAR of 1.16.0 instead of 1.9.2.
- The [schema of the assurance summary](docs/schema/assurance-summary-1.0.schema.json) accepts the summary of a run with
  all eleven controls. It stopped at ten, although `kcode assure` writes and verifies such a summary.
- Tests that run at the same time no longer share a temporary directory, which made mutation results differ between runs.

---

## [1.16.0] — 2026-12-29

### Added

- Add experimental native DevKit mutation diagnostics with exact-plan coverage receipts and shared initial test coverage; retain the full mandatory gate (issue #123).
- Expose the full-source DevKit mutation campaign as `composer mutation` (Specification §29.1, issue #123).
- Add full-source mutation configuration for the DevKit, including launcher integration tests, with raw outcome evidence (issue #123).
- Extend the dedicated conformance suite with checks for magic methods, static storage and global bindings, and readonly property hooks (issue #123).
- Provide a machine-readable console report for assurance planning, execution and verification without changing assurance evidence or decision semantics (issue #123).
- Provide a machine-readable quality-tool report for `complexity --json` with the normative check exit status (issue #123).
- Provide a machine-readable quality-tool report for `config:providers --json` with the check exit status (issue #123).
- Add an initial dedicated §29.2 conformance test suite covering inline type overrides and forbidden naming conventions (issue #123).
- Provide the Specification §29.1 Composer aliases for static analysis, style, complexity, algorithmic cost, unit tests and Psalm (issue #123).

### Changed

- Pin the signed KaririCode Specification v4.11.1 (E-102). This updates the bundled manifest, not mutation applicability or other admission controls.

- Retain the legacy internal exception catch families as abstract types; remove arbitrary constructors and obsolete factories in favor of coded named constructors. The CLI contract is unchanged (ADR-042, issue #123).
- Project dependency review and release admission JSON at a dedicated output boundary, preserving the existing document fields and verdicts (issue #123).
- Decode benchmark plans and command mode lists at the input boundary, preserving the typed plan and existing CLI contract (issue #123).
- Decode performance finding records at the interchange boundary while retaining typed, validated evidence and the existing report schema (issue #123).
- Give each integration test a private temporary directory so failure-path coverage is independent of the checkout location (issue #123).
- Performance reports project JSON and SARIF in a dedicated output boundary without changing either schema or evidence digest (issue #123).
- Resolve raw Docker configuration at the configuration boundary; keep DockerSettings immutable and typed (issue #123).

### Fixed

- Refuse incomplete complexity source reads and report preparation failures of configuration and complexity checks as incomplete (issue #123).
- Treat a project autoloader that stops `config:providers` before the check completes as incomplete, not passed (issue #123).
- Decode performance configuration at its input boundary, keeping the policy model typed and preserving the documented settings and diagnostics (issue #123).
- Keep steady-pass measurements as typed values and assemble their collection counts at the instruction gate boundary, preserving the existing lane evidence schema (issue #123).
- Identify the individual invalid `tools` entry in configuration diagnostics without printing its constraint value (issue #123).
- Respect `NO_COLOR` and redirected output in the CLI presentation and default tool colour flags (issue #123).
- Report coverage-export failures on stderr independently of PHP error-display settings.
- Validate decoded values and file iteration at their boundaries without inline type overrides on expressions (issue #123).

---

## [1.15.0] — 2026-12-28

### Added

- The README says what a version number of `kcode` promises, as §32.3 of the Specification asks: from this
  release on, 1.x keeps the documented commands, options, exit statuses, settings and JSON fields. Message texts,
  `.kcode/`, performance, what a check finds, the experimental commands and the PHP classes are not
  covered (ADR-042).
- The repository keeps its quality record (§29.4 of the Specification) in
  `docs/quality/QD-V4110-COMPLIANCE.md`: the measured result of each gate and the known divergences.

### Changed

- Bundle the signed KaririCode Specification 4.11.0 release manifest (commit
  `21e853c`, tag `v4.11.0`) and its exact SHA-256 pin, and declare the component against
  it in `composer.json` (4.8.1 before). 4.11.0 adds the README rules of E-101; its manifest
  changes no budget, rule or threshold of a check.
- A wrong setting that `kcode` used to ignore is refused, as §31.1 of the Specification asks (E-095). A
  `tools` of `devkit.php` that is not an array, `null` included, or that has an entry whose name or
  constraint is not a string, stops the command, as every other setting of another type does since 1.7.0;
  before, the wrong value or entry was left out and the default toolchain ran. A value of `KCODE_DOCKER` or `KCODE_NO_PROVISION` outside `1`, `true`, `yes`,
  `on`, `0`, `false`, `no` and `off` is refused with exit status 2 before the command runs; earlier
  releases took it for unset. An absent key and an empty variable keep their defaults. To upgrade, correct
  or remove the setting that the message names.
- `security:scan` no longer reports the `sha1()` of a Pwned Passwords range query, which sends five digits of
  the digest and stores nothing. It leaves out one form: `$hash = strtoupper(sha1($password));` as a statement
  of its own, in a class with a constant that holds `https://api.pwnedpasswords.com/range/` and a method that
  then reads `substr($hash, 0, 5)`. Nothing changes for `md5()`, `hash()` and any other form of `sha1()`; a
  method that makes the query and also stores `$hash` is a known miss (ADR-043).
- The README tells a developer who never saw the tool what it is for before the installation: the problem,
  a capability matrix, a first result that runs from an empty directory, and the *Limits*, *Errors*,
  *Conformance* and *Compatibility* sections. The table of commands by goal moved to the CLI reference, and
  the diagrams of the consumers, the knowledge pipeline, the evidence and the assurance pillars to the
  adoption, documentation, evidence and architecture guides.
- Define a capability-first README layout and a human G2 review rubric:
  practical use cases, actual supported functional families, adoption
  context, runnable examples, specific limits and source-bound evidence.
  Follows §17.2 of Specification 4.11.0 (E-101); no runtime or gate
  threshold changes.

### Fixed

- `security:scan`, `security:sca`, `security:image` and `security:dast` name a wrong setting of `devkit.php`.
  They said that no Composer project was found; the exit status stays 2.
- The documentation says what releases 1.11.0 to 1.14.2 changed: SECURITY.md names the runtime dependency and
  the promotion of the PHAR that main CI admitted, SPEC-002 and SPEC-003 the `config-providers` step of
  `kcode quality`, and the CLI reference the cognitive budget of `kcode complexity`.

---

## [1.14.2] — 2026-12-27

### Fixed

- Classify exactly three independently verified public Valkey catalog
  provenance findings in the audited Redis candidate as informational,
  retaining their original provider, rule, occurrence and finding count.
  The immutable provenance record, full audited source and manifest hashes,
  and each reported location must agree; any uncertainty remains blocking
  (ADR-041). The default Gitleaks rules and owner security policy are unchanged.

---

## [1.14.1] — 2026-12-27

### Fixed

- Transport the four exact signed Parser cognitive exceptions under Specification 4.10.3 E-100 in both complexity and PHPStan, with fail-closed provenance, method fingerprint and performance-lane checks.

---

## [1.14.0] — 2026-12-26

### Added

- Opt-in first-party PHPStan cognitive extension with the E-099 method
  reference and a conservative independent legacy class-budget check.
  Unsupported dependency-tree selectors fail closed; existing consumer
  configurations and dependency locks remain unchanged pending admission
  (ADR-040).

### Changed

- Pin the signed Specification 4.10.1 manifest (E-099), independently verified
  for the exact source commit and release artifact. `kcode complexity` refuses
  a missing or incompatible numerical cognitive reference; the ceiling remains
  15 and the existing PHPStan rules are retained during migration.

---

## [1.13.0] — 2026-12-26

### Added

- Explicit opt-in OpenGrep 2.2.0 code and configuration providers for the shipped rules (Specification §24.2, E-098). An ignored finding remains evidence and is evaluated by the owner policy.

- Owner-governed direct or explicit Composer transport for the unified security scan
  (ADR-036, SPEC-008/011/014, [#104](https://github.com/KaririCode-PHP/devkit/issues/104)).
  Configuration 1.1 binds transport to evidence, protects the provider environment
  and refuses insecure manifest transport in configuration 1.1. Configuration 1.0 retains its behavior and evidence format.

### Changed

- Bundle the signed KaririCode Specification 4.10.0 release manifest (commit
  `2e04f0f`, tag `v4.10.0`) and its exact SHA-256 pin. This changes neither
  the declared component verification levels nor the admission thresholds.

- Distinguish development quality and selected assurance controls from release admission in the Agent Skill.

### Fixed

- Release security admission checks the official component security floor under Specification §24.2–§24.3. General-purpose artifact admission for third-party repositories retains its owner-policy semantics.

- Distinguish the SQL-literal variable binding in an unambiguous first psql
  CREATE ROLE statement from a hard-coded password ([#108](https://github.com/KaririCode-PHP/devkit/issues/108)).
  Preserve findings for all ambiguous contexts, other credential patterns,
  and directly embedded SQL password literals. No ignore list or threshold
  changes.

- Reject an explicitly null assurance profile or profile map instead of treating it
  as absent, including a profile that was not selected (Specification §31.1).

- Consume generated Specification §22 ASVS minima when present, and optionally
  bind declaration checks to an independently supplied repository identity.
  A repository-bound check cannot pass with a historical manifest lacking
  those minima; this does not certify ASVS controls.

---

## [1.12.1] — 2026-12-22

### Fixed

- `kcode mcp` follows the stateless revision 2026-07-28 in five answers where it did not. An error about a
  message whose `id` cannot be read has no `id`, instead of `null`. `server/discover` needs the metadata of
  the request, as the other methods do. `ping` with that metadata is an unknown method, because the revision
  removed it. A protocol version that is not a string is refused with `-32602`, and no longer sent back with
  `-32022`. The client capabilities have to be a JSON object, so `[]` is refused. A client of the handshake
  revisions gets the same answers as before. The tests read the wire vectors that `kariricode/mcp` has too.

### Known limits

- `kcode mcp` does not claim full conformance with MCP 2026-07-28. A message that repeats a name is still read
  with its last value, so a request with two `id` members is answered under the last one. See
  [AI agents](docs/AI-AGENTS.md#mcp-server).

---

## [1.12.0] — 2026-12-22

### Added

- `kcode config:providers [source-dir]` builds each `ConfigProvider` of the project and checks its
  namespace, defaults and schema against each other. It exits 1 on a disagreement and 2 when a provider
  could not be asked, and says that the component was not booted.
- Experimental architecture policy preflight for bounded local files and a separate
  attested assessment report. See [the preflight contract](docs/spec/EXPERIMENT-ARCHITECTURE-PREFLIGHT.md).
- Experimental architecture policy 0.2 requires a pinned verifier binding for
  each required ID. A registered but unassigned verifier cannot satisfy that
  requirement. Legacy unscoped policies fail preflight.
- Experimental Configurator pilot: a manual workflow that observes the isolation of a sealed configuration.
  With an approved policy digest it signs the observations and assesses them. See [the pilot](tests/experiments/configurator-pilot/README.md).
- `kcode quality` runs that check between Psalm and PHPUnit when a class of the source implements
  `ConfigProvider`; a disagreement, or a provider that could not be asked, fails the pipeline. For any other
  project the report says that the step does not apply, in the text and as a `skipped` tool of `--json`
  with the reason in `output` ([ADR-035](docs/adr/ADR-035-declared-configuration-in-quality.md)).

### Fixed

- Composer discovery skips a directory that is executable, including one that `COMPOSER_BINARY`
  names, and goes on with the next candidate.
- `kcode perf:profile` enforces the size limit of the native profile while it reads the file.
- Publish the PHAR admitted by main CI, not a second build of the same commit.
  Check the admission run, provenance and asset digests before publication
  ([ADR-034](docs/adr/ADR-034-promote-the-admitted-phar.md)).

---

## [1.11.0] — 2026-12-21

### Changed

- Migrate audited DevKit failures to named exceptions in the official
  `kariricode/contract` families. Preserve existing SPL catch behavior and
  fail-closed audit decisions. Existing configuration and performance
  exception constructors and catch sites remain supported. The standalone PHAR embeds the required
  interfaces, not Composer or its toolchain.
  See [ADR-033](docs/adr/ADR-033-official-exception-contract.md).

---

## [1.10.0] — 2026-12-20

### Added

- `kcode --no-docker perf:profile` uses Excimer to collect native PHP stack
  samples from an explicitly selected local workload. Reports omit raw
  workload output and do not treat an empty profile as success
  ([ADR-031](docs/adr/ADR-031-native-stack-sampling.md)).

### Fixed

- The Gitleaks provider of `security:scan` no longer reports the SHA-256 recipe digests of
  `kariricode.lock` under `generic-api-key`; a credential anywhere else in that file still blocks
  ([ADR-032](docs/adr/ADR-032-recipe-digests-are-not-generic-api-keys.md)).

---

## [1.9.2] — 2026-12-18

### Fixed

- `kcode perf:cachegrind` no longer counts the first lane measured with OPcache high in some runs ([#77](https://github.com/KaririCode-PHP/devkit/issues/77)). kcode writes the probe just before that lane, and OPcache compiles a file saved less than two seconds before the request started without its optimizer and leaves it out of the cache (`opcache.file_update_protection`). The first run of the lane sometimes did that with the probe and the second never did, so the steady pass counted the probe's optimization: `cache-get/opcache` of KaririCode-PHP/cache counted about 8% high in one gate run out of three. The `opcache` and `jit` modes now run with `opcache.file_update_protection=0`, so no file is left out of the cache for being new; the counts of the runs that were right do not change, and neither do baselines recorded with them. The rule proofs, which write their probe before each lane, use the same modes. On the eight lanes of KaririCode-PHP/redis, whose first lane had moved by 1.9 % between two runs of 1.9.1, three runs with the fix gave each lane the same count, within 16 instructions of its baseline.

---

## [1.9.1] — 2026-12-17

### Changed

- `kcode` bundles the manifest of KaririCode Specification 4.8.1 (commit `9bc7283`, signed tag `v4.8.1`) in place of 4.8.0. 4.8.1 is a patch that changes no rule: it names Devkit 1.9.0 as the reference toolchain (E-093) and asks each proof workload to read what its form builds (E-094). The rules, the budgets and the defaults kcode applies are the same. `kcode spec:check` passes a project that declares 4.8.1, which 1.9.0 warned was checked against 4.8.0, and `kcode complexity` and `spec:check` name 4.8.1. `composer.json` declares 4.8.1.

---

## [1.9.0] — 2026-12-17

### Added

- `kcode adoption:review` emits blind onboarding tasks and compares submitted command, exit status and stdout with a pinned scenario. This optional pilot reports a match, not agent competence or attestation.
- `kcode perf:audit` reports five more loops whose cost grows with the square of their array, the rules `KC-PERF-004` to `KC-PERF-008` of Specification 4.8.0 (E-080): `array_unshift()` on an array the loop keeps; `in_array()` over `array_keys()`; a queue drained by `array_splice($a, 0, 1)`; and an array rebuilt on each iteration with the spread operator, `$a = [...$a, $x]`, or the union operator, `$a = $a + [...]`. Like the first three, each rule has two workloads under `tests/Fixtures/performance/` that `tests/performance-proof.php` measures with Valgrind at three sizes in the three modes, and CI repeats the proof. A rule reports the form its proof measures and no wider one: `array_search()` over `array_keys()`, a splice of another offset or length, the compound `$a += [...]`, which adds in place, and an array a statement of the loop body starts again are not reported. The schema of a finding, still `performance-finding-1.0`, admits the five rules. See [SPEC-015](docs/spec/SPEC-015-performance-audit-and-evidence.md).
- `kcode complexity` checks the entries a baseline keeps for a hot path, as §13.5 of Specification 4.8.0 asks (E-079): an entry whose reason is `hot-path:<benchmark>/<mode>`, optionally followed by a note, passes only while `devkit.php` declares that lane of `kcode perf:cachegrind`, a benchmark of `performance.benchmarks` in a mode of `performance.modes`. It fails when it names an undeclared lane or none, and the summary counts the accepted entries on a hot path. When the `performance` entry cannot be read, an entry kept for a hot path exits 2 with the error; a baseline without one is checked as before. See [ADR-030](docs/adr/ADR-030-hot-path-complexity-entries.md).

### Changed

- The README standard gives every repository the same License line: MIT, linked to the `LICENSE` of the devkit, © Walmir Silva / KaririCode Framework.
- `kcode` bundles the manifest of KaririCode Specification 4.8.0 (commit `9cbd54a`, signed tag `v4.8.0`) in place of 4.6.0. §13.3 states the rules `KC-PERF-004` to `KC-PERF-008`, which `kcode perf:audit` now reports (ADR-028: a rule reaches kcode with the version of the specification that states it). §13.4 now also asks the instruction gate of a component on the request path; kcode does not decide which components are, and `kcode perf:cachegrind` is the gate they run. The complexity budgets and the rules `spec:check` reads are unchanged. `kcode complexity` and `spec:check` now name 4.8.0, and a project that declares an earlier version gets the warning of an older `spec`. `composer.json` declares 4.8.0.

---

## [1.8.0] — 2026-12-11

### Changed

- `kcode` bundles the manifest of KaririCode Specification 4.6.0 (commit `520a3fd`, signed tag `v4.6.0`) in place of 4.5.0. §13.3 states the rules of `kcode perf:audit` and how a measurement proves each, §13.4 how `kcode perf:cachegrind` measures, and §29.1 adds both commands to the quality gate. The complexity budgets and the rules `spec:check` reads are unchanged. `kcode complexity` and `spec:check` now name 4.6.0, and a project that declares 4.5.0 or earlier gets the warning of an older `spec`, not a failure. `composer.json` declares 4.6.0.
- `kcode perf:cachegrind` takes from the bundled specification the modes, the tolerance and the warm-up that a component leaves out, and the highest tolerance a component may set. The values are the same: OPcache and the JIT, 1%, at most 50%, one warm-up pass. `tests/performance-proof.php` takes from it the rules it proves, the modes it counts in and the exponents 1.8 and 1.2. kcode refuses a manifest whose performance rules are missing or contradict themselves, and the tests fail when the manifest names other rules, modes, commands, settings or Valgrind options than kcode implements. See [ADR-028](docs/adr/ADR-028-performance-rules-from-the-specification.md).

### Security

- The release workflow publishes a version only from its signed tag, as §32.2 of the specification asks. The tag must be annotated, sit on the `main` revision whose gates passed and carry a signature that GitHub verifies. Without the tag the version waits; a lightweight tag, a tag on another commit or an unverified signature fails the run. The workflow no longer creates a tag, which made v1.5.0 and v1.7.0 lightweight. A release now also carries `kcode.cdx.json`, the CycloneDX 1.5 SBOM of its Composer locks, written after the PHAR and bound to it by its digest. See [ADR-029](docs/adr/ADR-029-release-from-a-signed-tag.md).

---

## [1.7.0] — 2026-12-11

### Added

- `kcode perf:audit` reports the loops whose cost grows with the square of their array, with three rules: `KC-PERF-001`, `in_array()` or `array_search()` on an array the same loop appends to; `KC-PERF-002`, an array rebuilt by `array_merge()` on each iteration; `KC-PERF-003`, a queue drained by `array_shift()` in the loop that tests it. Each rule has a proof: workloads of the flagged and the recommended form that `tests/performance-proof.php` measures with Valgrind at three sizes, without OPcache, with OPcache and with the tracing JIT, and which CI runs. A pattern without such a proof is not a rule. Findings carry the rule, the file relative to the project, the line and the occurrence; a path outside the project is refused. A baseline accepts findings with a reason and fails on an entry that no finding of a scanned file matches; `--sarif` writes SARIF 2.1.0 and `--json` the [evidence](docs/schema/performance-evidence-1.0.schema.json). The scanner, which the PHAR bundles, reads nikic/php-parser from the toolchain. See [ADR-027](docs/adr/ADR-027-performance-engineering-architecture.md) and [SPEC-015](docs/spec/SPEC-015-performance-audit-and-evidence.md).
- `kcode perf:cachegrind` counts with Valgrind's Cachegrind the instructions of one steady pass of each benchmark `devkit.php` declares under `performance.benchmarks`, with OPcache and with the tracing JIT by default, and compares them with the committed baseline: a count above it by more than the tolerance (1% by default) exits 1, a lane the baseline lacks exits 2. A benchmark compared to a reference measured in the same run is compared by ratio, which survives a new PHP build. Every run turns PCOV and Xdebug off, `XDEBUG_MODE` included, and proves through a probe that it ran in its mode: a loaded PCOV turns the JIT off without an error. The probe and its record live in a directory only the user can enter. `--update-baseline`, alone, records the counts of every configured mode.
- `kcode mcp` serves the performance audit as the read-only tool `perf_audit`: seventeen tools. The Agent Skill that `kcode agent:skill` prints names both performance commands. `kcode assure` has the opt-in control `performance`, whose reports the [assurance summary schema](docs/schema/assurance-summary-1.0.schema.json) knows.

### Changed

- `devkit.php` is read through typed readers, which check what a setting holds as well as its type: a list of directories that holds anything but strings, a map of rules keyed by anything but names, or `source_dirs` and `test_dirs` of another type stop the command with a configuration error that names the setting and the expected type. Before, only the type of a setting that has a default was compared, and such a value reached the generated configurations. An entry of the PSR-4 map of `composer.json` that is neither a string nor a list of strings is left out.
- Devkit meets the gate of KaririCode Specification 4.5.0 that `kcode spec:check` checks: `composer.json` declares ARFA 1.3 at level 1, ASVS level 1 and specification 4.5.0 under `extra.kariricode`; PHPStan at `level: max`, Psalm at `errorLevel="1"`, PHP-CS-Fixer with `@PER-CS3x0` and PHPUnit with `failOnRisky`, `failOnWarning`, `failOnNotice` and `failOnDeprecation` are committed at the root, without a baseline or a suppression, and `devkit.php` sets `root_configs`. The source is formatted with PER Coding Style 3.0. See [ADR-026](docs/adr/ADR-026-devkit-meets-the-specification-gate.md).
- `SECURITY.md` holds the threat model, the remediation time frames, the map of every OWASP ASVS 5.0 level 1 requirement to the test that verifies it or the reason it does not apply, and the supply chain, as §24.5 asks.
- CI runs `kcode spec:check`, `kcode perf:audit` on `src/` and the PHPUnit group `fail-closed` (the tests that inject a fault into a security path and expect a denial), checks that the PHAR holds no `.git` or `.github` path, and proves the rules of `kcode perf:audit` in the job `Performance Rule Proof`. The release candidate is scanned by `tests/security-self-scan.php` with the six providers of `kcode security:scan` required and a policy that blocks from severity `low`, where it was scanned by the two dependency audits under a policy that blocked from `high`.

### Fixed

- Two loops of Devkit matched a rule of `kcode perf:audit`: the modifiers of a trait alias rule were consumed with `array_shift()`, and the required security providers were checked for duplicates with `in_array()` on the list being built.

### Security

- The generated Psalm and PHPUnit configurations write a directory or a suite name as encoded XML text, the generated PHP-CS-Fixer and Rector configurations as a PHP string literal, and the generated PHPStan configuration as a quoted NEON string unless it is a plain path. Before, a name taken from `composer.json` or from the file system was written as it was, so a name holding a quote, `<`, `&` or a line break could change the structure of the file or end it as invalid.
- The fingerprints of the generated configurations and of the installed toolchain in `.kcode/state.json`, and the tag of the generated image, are taken with SHA-256 instead of SHA-1. A project upgraded to this version regenerates its configurations, reinstalls its toolchain from its lock and builds its image once.

---

## [1.6.0] — 2026-12-11

### Added

- `kcode docs:examples:run` runs the PHP examples of the documentation, as KaririCode Specification 4.5.0 (§17.3, release candidate) asks: the `php` fences of `README.md`, `README.pt-br.md` and the Markdown under `docs/` (decision records excepted), and the `php` fences inside the docblocks of `src/`. Each runs in a fresh PHP process after `vendor/autoload.php` and `tests/Documentation/prelude.php` when the project has one, with assertions on and every notice, warning and deprecation turned into an error; an example without `<?php` gets strict types. An example that opens with `// illustrative` is not run. Each has 30 seconds, or `--timeout=1..300`. A failure names the source and line of the example. The result is passed (exit 0), failed (exit 1) or incomplete (exit 2: no autoloader, no writable directory, no PHP); `--json` prints one document. Unlike the other `docs:*` commands it runs the project's code, as `kcode test` does, in the project container in Docker mode. See [ADR-025](docs/adr/ADR-025-documentation-examples-run.md).
- `kcode mcp` serves `docs:examples:run` as the tool `docs_examples`, annotated as running the project's code: sixteen tools.
- The README standard adds the *Limits* and *Compatibility* sections of Specification 4.5.0 (§17.4, §32.3).
- CI runs `kcode docs:examples:run` on the Devkit itself, after the documentation lint. The 17 interface listings of `docs/spec/` that are excerpts open with `// illustrative`; the other 9 examples run and pass.
- `kcode spec:check` checks a project against the KaririCode Specification that `kcode` bundles: the declarations of `composer.json` under `extra.kariricode` (the ARFA level and version and the ASVS level, required; `spec`, recommended) and the configuration committed at the root (the PHPStan level and baseline, the Psalm `errorLevel` and baseline, the PHP-CS-Fixer rule set, the PHPUnit attributes that fail a run, and `root_configs` in `devkit.php`, without which `kcode` runs its generated configuration). It runs no tool and writes no file. Each check is passed, warning, failed or incomplete; the result is `passed` (exit 0), `failed` (exit 1) or `incomplete` (exit 2), and a warning, such as a `spec` older than the bundled version or a rule-set name the specification accepts in place of the current one, does not fail. `--json` prints one document. See the [CLI reference](docs/CLI.md#specification-conformance).
- `kcode` bundles the `manifest.json` that the specification repository generates from its text, at the commit `resources/specification/pin.json` names, and refuses it when it differs from the SHA-256 of the pin. The PHAR includes both files. See [ADR-024](docs/adr/ADR-024-specification-manifest.md).

### Changed

- `kcode` bundles the manifest of KaririCode Specification 4.5.0 (release candidate, commit `3ba6023`) in place of 4.4.0: §17, the documentation standard, and §32.3, the compatibility promise, are new; the complexity budgets of §13 and the rules `spec:check` reads are unchanged. `kcode complexity` and `spec:check` now name 4.5.0, and a project that declares 4.4.0 or earlier gets the warning of an older `spec`, not a failure.
- `ProcessExecutor::execute()` takes an optional time limit: a process still running when it passes is killed (the direct child), and its `ToolResult` is `timedOut`, with exit code 124 and the output written before.
- The fence parser of `docs:examples` is shared with `docs:examples:run` (`MarkdownFences`); what `docs:examples` reports does not change.
- `kcode complexity` reads its budgets from the bundled specification manifest instead of constants of its script, and its summary names the version of the specification. The script refuses a manifest that counts in another way, and refuses to run without one, so it runs only through `kcode complexity`. The budgets are the same as before, in 4.4.0 and 4.5.0 alike.
- With `--json`, `kcode` sends the output of attached processes to standard error only for a command that prepares a toolchain or a container; `spec:check` prepares neither. The commands that accepted `--json` before all prepare a toolchain, so their output does not change.
- The source and the bundled scripts cite the specification by section only, and the comment `kcode migrate --keep-configs` writes to `devkit.php` reads "KaririCode Specification §31" instead of "KaririCode Spec V4.3.3 §31".

---

## [1.5.0] — 2026-12-10

### Added

- `kcode --help --json` lists the global options and every command as one JSON document, and `quality`, `test`, `analyse`, `cs:fix` and `rector` accept `--json` to print one JSON report: for each tool, its status, exit code, duration and output without terminal colour codes. Standard output then carries the document only, and provisioning writes to standard error. The exit codes do not change. See [ADR-020](docs/adr/ADR-020-agent-integration.md).
- `kcode agent:skill` prints an Agent Skill (`SKILL.md`) that teaches an AI agent which command answers which question, how to read the JSON results and exit codes, and which commands to run only when the user asks. It writes no file. The repository gains an `AGENTS.md` for agents that change Devkit. See [AI agents](docs/AI-AGENTS.md).
- `kcode mcp` serves fifteen safe commands to AI agents over the Model Context Protocol on stdio: the quality pipeline, the tests, static analysis, the code style check, the Rector preview, the assurance plan and run, the dependency audit, the secret scan, the complexity budgets, four documentation checks and the command list. It implements the stateless revision 2026-07-28 and the `initialize` handshake of older clients up to 2025-11-25. Each call runs one existing command as a child of the same launcher and returns its exit code, its bounded output and, when the command prints one, its JSON report. No tool changes source files, runs an arbitrary program, manages containers or scans an image or an application, and the untrusted startup mode refuses the server. See [AI agents](docs/AI-AGENTS.md#mcp-server).

### Changed

- CI runs on Devkit the gates it offers to the projects that adopt it: `kcode rector`, `kcode complexity`, `kcode secret:scan` on the repository, `kcode docs:lint`, and the tests with `--fail-on-risky` and `--fail-on-warning`. PHPStan, Psalm, the style check and Rector also check the bundled scripts, the PHAR builder and the launcher. The 144 breaches of the complexity budgets that `kcode complexity` found are refactored without a change of behavior, and the gate runs without a baseline. The internal security classes that the specifications describe take some of their arguments as one object: `BoundedExecutor` an `ExecutionBudget`, `PinnedProviderExecutor` a `ProviderPin`, `SecurityOrchestrator` a `ScannedSource` and an `ExecutionPlan`, `ProviderScanReport` a `ReportOrigin` and `SecurityEvidence` an `EvidenceContext`; [SPEC-006](docs/spec/SPEC-006-bounded-provider-execution.md), [SPEC-007](docs/spec/SPEC-007-provider-admission.md), [SPEC-010](docs/spec/SPEC-010-security-policy-engine.md), [SPEC-011](docs/spec/SPEC-011-security-evidence.md) and [SPEC-014](docs/spec/SPEC-014-security-orchestration.md) show the new signatures. Code Quality no longer repeats the style check and static analysis of CI; it keeps the validation of `composer.json`, the platform requirements and the audit of the project lock. The root `phpunit.xml`, which `kcode test` did not use, is removed. See [ADR-021](docs/adr/ADR-021-devkit-gates-itself.md).
- The tests count the coverage of the `bin/kcode` processes that the integration tests start, for the code each test declares it covers, as PHPUnit counts that of its isolated processes: the commands no longer count as untested. With new tests for the lines that were still not covered, the line coverage of `src/` goes from 67% to 99.2%, and CI fails when it is under 95%. See [ADR-022](docs/adr/ADR-022-coverage-of-launcher-processes.md).
- `kcode` looks for a tool and for Composer on `PATH` without starting a shell, and skips an empty or relative entry of `PATH`, which names a directory relative to where `kcode` runs, usually the project. `src/` no longer needs a Psalm suppression. See [ADR-023](docs/adr/ADR-023-path-search-without-a-shell.md).

### Fixed

- `kcode rector` and `kcode format` run again with current Rector releases on the `kariricode` profile, the default of every `kariricode/*` package. Its default sets no longer name `SetList::EARLY_RETURN`, which Rector removed when it moved the early-return rules into `SetList::CODE_QUALITY`, and which stopped Rector with "Undefined constant" before it read a file. A project that lists the set under `rector_sets` in `devkit.php` removes it there.
- `kcode init` replaces the `.kcode/build/` line that earlier releases wrote to `.gitignore` with `.kcode/`. It took any line that contained `.kcode/` for the entry, so it kept that line and left the toolchain beside the build directory, `.kcode/vendor/` included, visible to git. Only a line that names the directory itself now counts, and `init` reports what it changed in `.gitignore` instead of always saying that it added the entry.
- `kcode <command> --help` prints the usage line and the description of every command and runs nothing. Before, only the `security:*`, `assure`, `docs:*`, `agent:skill`, `mcp` and `evidence` commands answered it; the others ran with `--help` among their arguments, so `kcode init --help` initialized the project, `kcode test --help` installed the toolchain first, and `kcode sbom --help` wrote the SBOM to a file named `--help`. `run`, `exec` and `evidence` still hand a `--help` after their first argument to the program they run, and a `--help` after a literal `--` is passed on.
- `kcode sbom`, `kcode secret:scan` and `kcode complexity` refuse an argument they do not take with their usage line and exit code 2 instead of reading it as a file name or ignoring it, and `kcode complexity` names a missing source directory instead of failing with a PHP stack trace.
- `kcode secret:scan` no longer reports a URL whose part before the `@` is an IP address or `localhost` and a port, such as the URL-confusion test vector `http://127.0.0.1:8080@example.com`, as a credential in a URL. A user and a password before the `@` are still reported, an IP address with a password that is not a port included.
- `kcode --help` describes `docs:federate` by what it does, building a cross-component index, instead of repeating the description of `docs:export:verify`.
- `kcode security` runs the Composer that `COMPOSER_BINARY` names, as `docs/ARCHITECTURE.md` describes and as the commands that install the toolchain do. It ran the first `composer` on `PATH`, whatever the variable named.
- `security:image`, `security:dast` and `security:sca` refuse a path to Trivy, ZAP or Composer written with a `.`, `..` or empty segment, or, for Composer, with a control character, as an invalid argument before anything starts. Such a path passed the check of the option and was refused afterwards by the provider configuration, so the command ended with the message of an unexpected failure and no evidence.
- `kcode migrate --keep-configs` no longer prints "Found 0 item(s) that kcode replaces" when the only change is to turn on the root configs.
- `kcode security:image` refuses a Trivy report whose record of the operating system is not an object, or whose `EOSL` is not `true` or `false`, and the scan is incomplete. Before, such a record left the end-of-service-life check out, and an `EOSL` of `"true"` or `1` did not block the image.
- `kcode security:scan` refuses a Semgrep report whose `skipped_rules` is null, and a Gitleaks finding whose `SymlinkFile` is missing or null: the provider is in error and the scan incomplete. Before, both were read as empty.
- `kcode security:dependencies` and `kcode security:release` refuse an SBOM that lists one package name at two versions in the same lock, which no lock resolves: exit code 2, and `sbom-not-admitted` in the release admission. Before, the review gave the findings of the audit of that lock to the first of the two packages only. One name at one version in the project lock and another in the toolchain lock is still read.
- `kcode assure --verify` checks the SHA-256 of the knowledge export on the bytes it inspects, and refuses an export replaced after its digest was checked with `evidence-digest-mismatch`. Before, it hashed `knowledge.json` and then read it again to inspect it, so an export that took the place of the recorded one between the two reads was inspected in its stead.
- `kcode docs:export:verify`, `docs:federate`, `docs:portal` and `docs:portal:content` refuse a knowledge export that holds a number beyond the range of a float, such as `1e999`, with the issue `Invalid JSON.`, and `kcode assure --verify` refuses it with `evidence-not-verified`. Before, the number decoded to infinity, which the digests of the export cannot encode, and the command stopped with "Inf and NaN cannot be JSON encoded" instead of writing its report.

---

## [1.4.0] — 2026-12-09

### Added

- `kcode assure`: one run of the engineering controls a profile selects, each of them an existing `kcode` command started by the same launcher and judged by its exit status. Two profiles: `fast` (style and static analysis) and `standard` (adds tests and the dependency audit, and the security scan as an optional control). A project adds, changes or removes controls per profile under `assurance` in `devkit.php`, also `mutation`, `complexity`, `architecture`, `documentation` and `secrets`, and `--plan` prints the effective plan without running anything. The result is `passed` (exit 0), `failed` (exit 1, findings) or `incomplete` (exit 2, a control did not complete or a required control is unavailable); an optional control that is unavailable is shown and does not block. `--evidence` writes the versioned summary `assurance.json` ([schema](docs/schema/assurance-summary-1.0.schema.json)) with the declared source, the effective policy, the status of every control, the tool versions and the SHA-256 of the reports the controls leave beside it: scan evidence and SARIF, architecture report, knowledge export. The summary repeats no tool output. `--verify` checks such a directory against a digest and a source obtained apart from it, including the scan evidence under the owner documents and the knowledge export, and repeats the decision; a run records no summary that this check refuses. No profile starts `security:image` or `security:dast`, and `quality`, `security`, `secret:scan`, `sbom` and the other commands are unchanged. Validated on a standalone library and a Symfony 7.4 application through the source launcher and through the PHAR, on the host and in the Devkit container: see the [adoption guide](docs/ADOPTION.md#unified-assurance-workflow). The revision and the source digest are declared by the caller, and digests are consistency checks, not signatures.
- `kcode security:sca`: audit `composer.lock` with a pinned Composer executable through the trusted-host security orchestrator and print canonical evidence. Advisories and abandoned packages are findings (exit 1); an unavailable tool, a tool failure, missing advisory access or an unsupported report is an incomplete audit (exit 2), never a pass. Supports stable Composer 2.8.0 and newer 2.x, with the exit status checked per release. Refuses projects that set `config.audit` or `config.policy` or that disable packagist.org. `--scope=toolchain` audits `.kcode/composer.lock` and reports it as the separate `composer-audit-toolchain` provider; a missing toolchain lock is an incomplete audit, not a pass.
- `kcode security:scan`: one run of the providers an owner configuration names, each with an executable pinned by path and SHA-256, under an owner policy. Prints a readable summary and writes canonical evidence JSON (`--json`) and SARIF 2.1.0 (`--sarif`). Exit 0 when every required provider completed and no finding blocks, 1 when findings block, 2 when a provider is missing or did not complete or the input is invalid. `--only` runs a subset; a required provider that is left out makes the result incomplete. Providers: the two Composer audits, `psalm-taint` (Psalm 6 taint analysis with a generated configuration), `gitleaks` (Gitleaks 8.25.0 or newer, fully redacted, own configuration) and `semgrep` (Semgrep 1.188.0 or newer with eight PHP rules shipped in `resources/security/semgrep-php.yaml`). Suppression the scanned project controls is switched off or the project is refused: `.gitleaksignore`, `gitleaks:allow`, `nosemgrep`, `.semgrepignore` and `@psalm-suppress` of taint issues do not hide findings. No tool message, matched code or secret is printed or stored. Devkit installs none of the tools; Gitleaks and Semgrep are optional installs. Host only.
- The `semgrep-config` provider of `kcode security:scan`: configuration checks with the Semgrep release the `semgrep` provider already uses and twelve rules shipped in `resources/security/semgrep-config.yaml`. It reads the root `composer.json`, the GitHub Actions workflows, the Dockerfiles and the PHP ini files of the project, outside `vendor/`, `node_modules/`, `.git/` and `.kcode/`, and reports: a run step that expands untrusted GitHub context, a `pull_request_target` workflow that checks out the pull request, an action of another owner not pinned to a commit, `write-all` token permissions; a download piped into a shell or PHP, a base image without tag or with `latest`, a last `USER` that is root; `allow_url_include`, a session identifier in the URL and `display_errors` switched on; Composer transport security switched off and every plugin allowed. Findings have the category `configuration`, with file, line, severity and CWE. A workflow or Dockerfile that Semgrep cannot parse and a configuration file with an unsupported name make the scan incomplete, never clean. The provider runs when the owner configuration names it, and it needs no Docker and no network access.
- `kcode security:image`: an opt-in vulnerability scan of one explicitly selected container image with a Trivy executable pinned by path and SHA-256 (stable 0.x, 0.71.1 or newer). The image is a registry reference pinned by digest, read from its registry without credentials, or an archive in the `docker save` format; no Docker, containerd or Podman is used and a tag is refused. Findings are normalized in the `infrastructure` category with the package, its installed version and the vulnerability identifier, under the owner policy, with a summary, evidence JSON bound to the image digest or to the SHA-256 of the archive, and SARIF 2.1.0. A distribution release at its end of service life is a blocking finding. An unavailable executable, a failed scan, an image without a package inventory, a report for another image and a report too large to list are an incomplete scan (exit 2), never a pass. No advisory text and nothing Trivy prints is exported. No other command scans an image, and Devkit installs no scanner. See [opt-in advanced checks](docs/security/ADVANCED-CHECKS.md).
- `kcode security:dast`: an opt-in active scan of one explicitly selected and authorized application with a ZAP release pinned by path and SHA-256 (stable 2.x, 2.17.1 or newer, run with Java 17 or newer). The target is an origin of the loopback interface over plain HTTP on a port from 1024 to 65535, and an owner authorization document, admitted by its SHA-256 ([schema](docs/schema/active-scan-authorization-1.0.schema.json)), must list it; a host name, another address, TLS, a path and a target the document does not list are refused before ZAP is started. Devkit starts neither the application nor any isolation, and no other command sends a request to an application. ZAP runs once, without a browser, limited to at most 300 seconds, with its proxy and its callback receiver on the loopback interface, its API off and its files in a private directory that is removed afterwards; the scope is the exact origin, and a report that names any other site or request is discarded. Findings are normalized as `control` findings with the request method, the path, the input name, the reference of the ZAP alert, its risk as the severity, its confidence and its CWE, under the owner policy, with a summary, evidence JSON bound to the SHA-256 of the origin, and SARIF 2.1.0; no alert text, attack or response is exported. An unavailable launcher, a stopped scan, a failed plan, a target that does not answer and a report that is missing, empty or too large to list are an incomplete scan (exit 2), never a pass. See [opt-in advanced checks](docs/security/ADVANCED-CHECKS.md#authorized-application-scan-kcode-securitydast).
- `kcode security:dependencies`: a dependency and license review from the SBOM of `kcode sbom` and, optionally, the evidence JSON of `security:scan` or `security:sca`. It reports the packages of each scope (runtime, development, toolchain), whether each declares SPDX license identifiers, other license text or no license, and the dependency-audit findings recorded for each package, attributed to the lock that audit covers. A scope whose audit is absent or did not complete is shown as such, not as free of findings, and missing license data is never counted as acceptable. Prints a summary and writes JSON (`--json`, schema `docs/schema/dependency-review-1.0.schema.json`). Exit 0 when the review was produced, 2 when an input is not admitted or the evidence holds findings for packages the SBOM does not list. It runs no tool, takes no blocking decision and makes no statement of license compliance.
- `kcode security:release`: the release admission of a built artifact as the build of an expected source revision. Five controls give one result. `artifact-integrity`: the artifact matches the one entry of its `sha256sum` checksum file. `provenance`: its GitHub artifact attestation (SLSA build provenance in a Sigstore bundle) verifies against the Sigstore trust roots and names the expected repository, revision, ref and workflow, on a GitHub-hosted runner. `security-scan`: the `security:scan` evidence of that revision verifies under the owner documents, holds no blocking finding and holds a completed dependency audit for each lock. `dependency-inventory`: the SBOM has no unresolved requirement and agrees with the evidence. `license-review`: reported, never judged. Exit 0 admitted; 1 rejected, when every control was evaluated and at least one failed; 2 incomplete, when a control could not be evaluated or the input is invalid. A missing or unverifiable input is never an admission. Each control that did not pass comes with one fixed remediation sentence; `--json` writes the report (schema `docs/schema/release-admission-1.0.schema.json`). The attestation is verified by a GitHub CLI pinned by path and SHA-256 (validated with 2.106.1), which fetches the trust roots Sigstore and GitHub publish. Devkit holds no key, no certificate authority and no trust root, signs nothing, publishes nothing, uses no GitHub token and claims no SLSA level. Linux host only; GitHub-hosted runners and workflows of the same repository only.
- An untrusted startup mode, `--untrusted` or `KCODE_UNTRUSTED=1`, that refuses project execution before the autoloader loads and admits only `kcode security:doctor`, which reports the mode and runs no check. The trusted mode remains the default.
- The trusted-host security foundation the security commands share: a Linux bounded execution primitive for direct child processes, with an explicit environment, a monotonic deadline, a combined output budget, cooperative cancellation and operational outcomes; pinned executable admission by path and SHA-256, with no `PATH` fallback and no implicit installation; strict declarative owner configuration and policy, admitted by their digests ([configuration schema](docs/schema/security-configuration-1.0.schema.json), [policy schema](docs/schema/security-policy-1.0.schema.json)); normalized findings with deterministic provider-scoped fingerprints ([schema](docs/schema/security-finding-1.0.schema.json)); fail-closed policy evaluation over required providers, declared pins, scopes and a severity threshold, where unknown severity and incomplete reports block; and canonical evidence bound to the declared source and run context, with independent digest verification and policy recomputation ([schema](docs/schema/security-evidence-1.0.schema.json)). The foundation does not authenticate publishers, measure the source tree or contain hostile processes.
- A labeled detection corpus and a real-tool regression for the unified scan, run in the PHAR job for the source launcher and the PHAR, with Gitleaks pinned by SHA-256 and Semgrep installed with `pip --require-hashes`. Observed precision, recall, blind spots, versions and timings are recorded in `docs/security/SECURITY-REGRESSION.md`; they describe that corpus only.
- Host-only documentation commands, which read the project without executing it:
  - `docs:discover` and `docs:verify`: deterministic inventories of the documentation sources with SHA-256 hashes, and minimum structural checks. They do not certify documentation accuracy.
  - `docs:lint` and `docs:provenance`: bounded Markdown checks and Git blob identity verification.
  - `docs:extract` and `docs:examples`: named PHP declarations and example inventories with source locations and hashes. The extraction schema, at 1.11, covers methods, parameters, properties, constants, enum cases and property hooks, relationships and resolved type names, hierarchies, method and member composition, API candidates and PHPDoc tags. Example parsing does not execute code.
  - `docs:coverage`, `docs:examples:verify`, `docs:references` and `docs:quality`: opt-in gates for PHPDoc presence, example syntax and Markdown anchors, and their aggregation.
  - `docs:architecture`: declaration and namespace dependency graphs, coupling, strongly connected components, instability, abstractness and distance, and opt-in namespace boundary rules.
  - `docs:traceability` and `docs:traceability:coverage`: explicit links between specifications, decisions, contracts, tests and evidence, with source hashes and unresolved-link diagnostics, and their coverage.
  - `docs:evidence:verify`: pinned evidence digests.
  - `docs:export`, `docs:export:verify` and `docs:federate`: a canonical knowledge envelope with independently versioned sections, deterministic content digests, gate diagnostics and optional Git provenance or release binding; independent integrity and admission checks; and multi-component federation with unique symbol ownership and a component graph.
  - `docs:portal` and `docs:portal:content`: release-admitted or preview portal catalogs with version-scoped routes, source identities, API navigation and search metadata, and verified page hydration with Markdown bytes, public API members, engineering report views, bounded raster assets and source-scoped multilingual navigation.

### Changed

- Framework-independent adoption: a project is adopted through `devkit.php`, `devkit.lock` or `.kcode/`, and an explicit `auto_provision` decides automatic installation. The quality profile is selectable: `generic` (PSR-12, Rector code quality, no `src/Contract` exclusion, no forced PHP 8.4 migration) or `kariricode` (the rules of 1.3.1). A `kariricode/*` package keeps the `kariricode` profile; every other project now defaults to `generic`, so a project that relies on the 1.3.1 rules sets `'quality_profile' => 'kariricode'`.
- `kcode sbom`: the CycloneDX 1.5 document now states the dependency graph the locks resolve (`dependencies`), the scope of every package (`kariricode:devkit:scope`: runtime, development, toolchain), the exact source and dist references, the requirements no locked package satisfies (`kariricode:devkit:unresolvedRequirement` and an `incomplete` composition) and whether the toolchain was inventoried (`kariricode:devkit:toolchain`). Corrections to the earlier output, which the official schema rejected for some projects: a declared license is an `id` only when it is an SPDX identifier of the CycloneDX 1.5 list and a `name` otherwise; package URLs are lowercase with a percent-encoded version; a hash is written only for a well-formed dist SHA-1; a project without a package name is named after its directory; a locked package without a usable name or version stops the command. The printed summary line has a new format. CI validates the output against the official schema, pinned by SHA-256.
- Documentation: the independent consumers and the knowledge pipeline, with Mermaid diagrams; the security architecture, threat model, policy, research and roadmap; and a guide for each new command.

### Fixed

- A `composer.json` that is not valid JSON stops every `kcode` command with a message instead of an uncaught exception.
- `kcode security` reports a Composer audit failure without asserting that vulnerabilities were detected.
- `kcode secret:scan` withstands regular-expression errors and control characters in diagnostic paths, and reports findings in a stable order.

### Security

- CI and Code Quality pin their actions, restrict credentials and job permissions, bound their runs and audit the resolved toolchain dependencies. The release workflow admits an artifact only with the digests its candidate job produced and after repeating the gate checks.
- CI attests the PHAR candidate of every main revision with `actions/attest` in a job that holds the signing permissions and runs no project code, and a read-only job checks that `security:release` admits it and holds it back when it is modified, when another revision is expected and when its evidence is missing. Nothing is published. The release workflow attests the release PHAR the same way, verifies the attestation with `gh attestation verify` before it creates the release, and publishes the bundle as the asset `kcode.phar.sigstore.json`; 1.4.0 is the first release published that way.
- A coordinated vulnerability disclosure policy ([SECURITY.md](SECURITY.md)) and a dependency-free synthetic security preflight in the CI quality job.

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

[Unreleased]: https://github.com/KaririCode-PHP/devkit/compare/v2.0.0...HEAD
[2.0.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.16.0...v2.0.0
[1.16.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.15.0...v1.16.0
[1.15.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.14.2...v1.15.0
[1.14.2]: https://github.com/KaririCode-PHP/devkit/compare/v1.14.1...v1.14.2
[1.14.1]: https://github.com/KaririCode-PHP/devkit/compare/v1.14.0...v1.14.1
[1.14.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.13.0...v1.14.0
[1.13.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.12.1...v1.13.0
[1.12.1]: https://github.com/KaririCode-PHP/devkit/compare/v1.12.0...v1.12.1
[1.12.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.11.0...v1.12.0
[1.11.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.10.0...v1.11.0
[1.10.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.9.2...v1.10.0
[1.9.2]: https://github.com/KaririCode-PHP/devkit/compare/v1.9.1...v1.9.2
[1.9.1]: https://github.com/KaririCode-PHP/devkit/compare/v1.9.0...v1.9.1
[1.9.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.8.0...v1.9.0
[1.8.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.7.0...v1.8.0
[1.7.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.6.0...v1.7.0
[1.6.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.5.0...v1.6.0
[1.5.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.3.1...v1.4.0
[1.3.1]: https://github.com/KaririCode-PHP/devkit/compare/v1.3.0...v1.3.1
[1.3.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.2.2...v1.3.0
[1.2.2]: https://github.com/KaririCode-PHP/devkit/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/KaririCode-PHP/devkit/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/KaririCode-PHP/devkit/compare/v1.1.4...v1.2.0
[1.1.4]: https://github.com/KaririCode-PHP/devkit/compare/v1.1.3...v1.1.4
[1.1.3]: https://github.com/KaririCode-PHP/devkit/compare/v1.1.2...v1.1.3
[1.1.2]: https://github.com/KaririCode-PHP/devkit/compare/v1.0.1...v1.1.2
[1.0.1]: https://github.com/KaririCode-PHP/devkit/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/KaririCode-PHP/devkit/releases/tag/v1.0.0
