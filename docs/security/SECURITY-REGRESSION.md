# Security regression and acceptance

Run from a trusted Linux source checkout with PHP 8.4+:

```bash
php tests/security-regression.php
php tests/security-orchestrator.php
```

These dependency-free integration preflights run before Composer in the existing CI quality job and fail nonzero on any failed check. They use synthetic providers, real direct subprocesses and the production config, admission, execution, finding, policy and evidence contracts. The pin computed from PHP_BINARY is for tests only. They do not validate a real scanner, hostile-process isolation, publisher identity or general redaction.

Local reduced-tree PHP 8.4.24: 24 foundation + 32 orchestration = 56 checks passed. Includes invalid documents and digests, clean/blocking findings, malformed output, missing/duplicate controls, timeout, output overflow, cancellation, wrong pins, forged decision, and changed evidence context.

The essential acceptance criteria are in [P0 closure](P0-CLOSURE.md). Existing full CI and Code Quality gates (including PHPUnit, PHPStan, Psalm, style and PHAR) must pass on the exact closing revision. No additional workflow, skipped gate or assertion of release readiness. P1 integrates actual scanner protocols, CLI and sanitized reports with provider-specific regressions. External isolation and standard supply-chain verification are separate future capabilities, not custom infrastructure requirements. Repository protection and disclosure channel confirmation remain maintainer responsibilities.

## P1.1 and P1.2 — Composer provider

```bash
php tests/security-composer.php
php tests/security-composer-real.php "$(realpath "$(command -v composer)")"
```

The first script is a third dependency-free preflight: 36 checks of the adapter, for both lock scopes,
and of the pinned process with a stand-in executable (92 checks across the three preflights). The
second needs `composer install`, a real Composer 2.8.0 or newer and network access; it runs
`kcode security:sca` against reference locks and makes 22 checks, 8 of them for the toolchain scope.
PHPUnit adds `ComposerAuditAdapterTest` and `SecurityScaCommandTest`. A passing stand-in test does not
show real-tool compatibility; the real-tool results per Composer release are in the
[Composer provider](COMPOSER-PROVIDER.md) document.

## P1.3 to P1.7 — Unified scan and detection regression

```bash
php bin/kcode test --filter='SecurityScanCommandTest|SecurityReportTest|PsalmTaintAdapterTest|GitleaksAdapterTest|SemgrepAdapterTest|SourceScopeTest|ConfigurationScopeTest'
php tests/security-scan-real.php --composer=<file> --psalm=<file> --gitleaks=<file> --semgrep=<file> [--kcode=build/kcode.phar] [--report=<directory>]
python3 tests/json-schema-check.py <schema.json> <document.json>...
```

The PHPUnit classes cover the adapters, the report rendering and the command contract with stand-in
executables. `tests/security-scan-real.php` runs [`kcode security:scan`](SECURITY-SCAN.md) with the
real tools on the [labeled corpus](../../tests/Fixtures/security-corpus/README.md) and the reference
locks. It needs Linux, `composer install`, `git` and network access to packagist.org, and it computes
the pins from the executables it is given. Its 45 checks cover:

- the vulnerable project: exit 1, six complete providers, Psalm and Semgrep findings equal to the
  labels line by line in the PHP sources and in the configuration files, exactly the planted secrets,
  project and toolchain advisories kept apart, no secret and no tool message in the summary, the
  evidence or the SARIF report;
- the clean project: exit 0 and no finding on any labeled safe line or credential lookalike;
- the policy threshold, each provider alone with `--only`, and an optional provider that is not installed;
- incomplete scans that must not pass: wrong executable digest, `.gitleaksignore`, unreadable
  directory, syntax error, `@psalm-suppress`, missing `vendor/autoload.php`, missing toolchain lock;
- suppression that must not work: `gitleaks:allow`, `nosemgrep`, `.semgrepignore`, `.gitignore` and
  Semgrep's default ignore patterns inside a Git repository;
- the configuration provider: see [P3.1](#p31--configuration-checks).

With `--report` the script keeps the evidence and SARIF files of the two full runs.
`tests/json-schema-check.py` validates them against the evidence schema of this repository and the
official SARIF 2.1.0 schema; it needs the Python `jsonschema` package and reads nothing from the network.

### Observed detection

Measured on 2026-12-08 on Linux x86-64 with PHP 8.4.21, Composer 2.8.12, Psalm 6.21.4, Gitleaks 8.30.1
and Semgrep 1.188.0. A case is one labeled line, one planted value or one package. The numbers describe
this corpus only: it is small and was written alongside the rules, so they are a regression baseline
and not an estimate of accuracy on other code.

| Detector | True positives | False positives | False negatives | True negatives | Precision | Recall |
|---|---|---|---|---|---|---|
| `composer-audit` | 2 | 0 | 0 | 1 | 1.00 | 1.00 |
| `composer-audit-toolchain` | 2 | 0 | 0 | 1 | 1.00 | 1.00 |
| `gitleaks` | 5 | 0 | 2 | 7 | 1.00 | 0.71 |
| `psalm-taint` | 21 | 4 | 7 | 10 | 0.84 | 0.75 |
| `semgrep` | 37 | 2 | 5 | 28 | 0.95 | 0.88 |
| `semgrep-config` | 26 | 1 | 3 | 26 | 0.96 | 0.90 |

Known blind spots and false alarms, each a labeled case that the regression pins:

| Detector | Missed (false negatives) | Reported although safe (false positives) |
|---|---|---|
| `gitleaks` | Low-entropy password; token split across two string literals | none in the corpus |
| `psalm-taint` | `$_SERVER` header; `php://input`; value read back from the database; request object without taint annotations; argument passed to a closure; `mail()` headers; flow masked by a shorter flow into the same sink | Value validated by a regular expression before `exec()`; `urlencode()` in a header; `unserialize()` with `allowed_classes` set to false; `json_encode()` with the HEX flags |
| `semgrep` | TLS verification switched off through a property; MD5 of a PIN (the rule keys on names such as `password`); one-time code taken straight from `rand()`; XML parser options held in a variable; SQL built with `sprintf()` | Column name taken from an allow-list; SHA-256 of a file whose variable name holds `password` |
| `semgrep-config` | Untrusted context in the `script` input of an action; download piped into a shell from an address that holds `&`; ini value taken from the environment | Comparison expression over an untrusted context in a `run` step |

### Execution time

Wall-clock seconds of one `kcode security:scan` in one run of the regression through the source
launcher, with the versions above. The corpus projects hold three to six PHP source files and seven
to nine configuration files.

| Run | Seconds |
|---|---|
| All six providers, vulnerable project | 9.3 |
| All six providers, clean project | 9.9 |
| `composer-audit` alone | 1.3 |
| `composer-audit-toolchain` alone | 1.0 |
| `gitleaks` alone | 0.6 |
| `psalm-taint` alone | 2.2 |
| `semgrep` alone | 2.5 |
| `semgrep-config` alone | 2.6 |

That run of the whole regression took 63.2 seconds; the six runs of the first five rows of the next
table, on the same machine, took between 55.9 and 64.9 seconds. The providers run one after another,
and the Composer times include the request to packagist.org. These figures say nothing about a large
project.

### Environments

| Environment | Result |
|---|---|
| Source launcher (`bin/kcode`), host | 45 of 45 checks |
| PHAR (`build/kcode.phar`), host | 45 of 45 checks |
| Gitleaks 8.25.0 in place of 8.30.1 | 45 of 45 checks, same table |
| Psalm 6.0.0 in place of 6.21.4 | 45 of 45 checks, same table |
| Composer 2.11.3 in place of 2.8.12, source launcher and PHAR | 45 of 45 checks, same table |
| Semgrep 1.100.0 | Not supported: its parser stops at a typed class constant, and the scan ends as `error` |
| DevKit container (`--docker`) | Not supported: the command refuses to run through the container |
| PHP 8.4.27 with Xdebug 3.5.3 and OPcache loaded, in an image built from `php:8.4-cli` | Composer provider: 22 of 22 checks. Psalm provider alone: `complete` without findings on a clean sample project and with both taint findings on a tainted one |
| Inside a container image, as its host | Not validated for the unified scan as a whole: Gitleaks and Semgrep were not run there. The Composer provider passes in `php:8.4-cli`, and the row above covers Psalm |

CI runs the regression in the existing PHAR job for the source launcher and the PHAR, with Gitleaks
8.30.1 verified by SHA-256 and Semgrep 1.188.0 installed from `tests/semgrep-pip.lock` with
`pip --require-hashes`, and then validates the evidence and SARIF files against their schemas.

The local runs of 2026-12-08 for the 45-check regression were made in a private mount namespace whose
`resolv.conf` named another resolver, because two resolvers of the machine dropped queries that day
and the Composer providers then ended as `error`. Nothing else differed from a plain run.

## P3.1 — Configuration checks

The `semgrep-config` provider is part of the regression above and runs with the same real Semgrep.
Ten of the 45 checks are about configuration files. The fixtures are the three `config.txtar`
archives of the [corpus](../../tests/Fixtures/security-corpus/README.md#configuration-files) and the
`composer.json` the regression writes for each project.

| Fixture | Expected | Observed with Semgrep 1.188.0 |
|---|---|---|
| Unsafe configuration of the vulnerable project | 26 labeled lines reported with their rule, 1 labeled false alarm, 3 labeled misses, 2 labeled lines not reported | as labeled |
| Safe configuration of the clean project | none of 24 labeled lines reported | as labeled |
| Unsafe Dockerfiles and ini files under `vendor/`, `.kcode/`, `node_modules/` and `.git/` | not read | not reported |
| Dockerfiles named `dockerfile`, `app.Dockerfile` and `Containerfile.ci` | read by the Dockerfile rules | one finding each, reported without blocking under a `high` policy |
| Workflow that is not YAML; Dockerfile Semgrep parses in part | provider `error`, result incomplete, exit 2 | as expected |
| `composer.json` cut short | refused before any provider runs, exit 2, no exception text | as expected |
| Ini file with unreadable lines and one unsafe directive | still read line by line | the directive is reported, exit 1 |
| `composer.json` with `"disable-tls": true` | reported and blocking | as expected |
| Dockerfile in a directory whose name holds a space | provider `error` with the reason, exit 2 | as expected |

PHPUnit covers what needs no tool: `ConfigurationScopeTest` (15 tests) for the file selection, the
excluded directories, symbolic links, unsupported names and limits; `SemgrepAdapterTest` (54 tests, 10
of them for the configuration provider) for the arguments, the two rule files and the report checks;
`SecurityScanCommandTest` (84 tests, 11 of them for the configuration provider and the malformed
manifest) for the command with a stand-in executable.

## P3.2 — Container image scan

```bash
php tests/security-image-real.php --trivy=<file> --cache=<directory> [--kcode=build/kcode.phar] [--report=<directory>]
```

`kcode security:image` has its own regression, because it is a separate opt-in command with its own
tool. It runs a real Trivy on the four fixtures of `tests/Fixtures/security-image`: three image archives
the script builds from text files, without a container engine, and one public image pinned by digest,
read from its registry. It needs network access to that registry and to the Trivy vulnerability
database. The guide is [Opt-in advanced checks](ADVANCED-CHECKS.md#container-image-scan-kcode-securityimage).

| Fixture | Expected | Observed with Trivy 0.71.1 and 0.77.0 |
|---|---|---|
| Synthetic image: Alpine 3.10.2 with `musl` 1.1.22-r2, PHPMailer 5.2.17 and one unpublished package | the scan fails; 11 labeled findings, among them the end of service life of the release; no finding on the unpublished package; evidence bound to the SHA-256 of the archive; image ID of the built image; no advisory text in the summary, the evidence or the SARIF report | as labeled |
| Synthetic image whose only package is not a published one | the scan passes with no finding and names the inventory it checked | as expected |
| Synthetic image without a package inventory | incomplete, exit 2, never clean | as expected |
| File that is no image archive; archive that does not exist | incomplete without the message of the tool; refused before any scan | as expected |
| Executable with another SHA-256; missing executable; release 0.69.4; executable of another release than declared | not started; unavailable; refused; incomplete | as expected |
| Public image `alpine@sha256:72c42ed48c3a2db31b7dafe17d275b634664a708d901ec9fd57b1529280f01fb` | read from the registry; the scan fails; 29 labeled findings; evidence bound to the digest | as labeled |
| References with a tag, without a digest and with a tag and a digest | refused before any scan | as expected |
| Digest the registry does not hold; registry that cannot be reached | incomplete, exit 2 | as expected |

Observed on these fixtures only: every labeled finding was reported (11 of 11 and 29 of 29) and the
package labeled safe had none. The labels describe what the vulnerability database held on 2026-12-08
for releases whose advisory lists are closed. A finding the fixtures do not label is counted and does
not fail the regression; a labeled finding that is missing does. This is not a measure of detection in
general.

Validated on 2026-12-08 with PHP 8.4.21 on Linux x86-64: 28 of 28 checks with Trivy 0.71.1 and with
Trivy 0.77.0, each through the source launcher and through the PHAR. One run took 7 seconds on the
final working tree, with the database in the cache, and up to 47 seconds in earlier runs of the day,
when the registry step alone took up to 27 seconds. From an empty cache the first run took 54 seconds,
which includes the download of the database (145 MiB, 1.96 GB on disk). The evidence and SARIF files of the runs are valid against
`docs/schema/security-evidence-1.0.schema.json` and the SARIF 2.1.0 schema.

PHPUnit covers what needs no tool: `ImageSelectionTest` (32 tests) for the reference grammar and the
measurement of an archive; `TrivyImageAdapterTest` (52 tests) for the arguments, the report checks, the
normalization and the limits, with report shapes taken from the output of both releases;
`SecurityImageCommandTest` (52 tests) for the command with a stand-in executable, among them the
explicit environment, the empty private working directory, eleven kinds of tool failure and the reports
that are too large to list.

The existing PHAR job of CI runs the regression for both launchers with Trivy 0.77.0, downloaded from
its release and verified by SHA-256, and validates the evidence and SARIF files against their schemas.
Trivy 0.71.1 is validated locally only. The CI runs of the revision are recorded in the
[roadmap status](SECURITY-ROADMAP.md#status) once they exist.

### Measurements on public images

Five public images were scanned once on 2026-12-08 with Trivy 0.77.0, to size the limits of the
command. They are not fixtures: their vulnerability counts change with the database.

| Image | Release | Vulnerabilities | Trivy report | `kcode security:image` |
|---|---|---|---|---|
| `php@sha256:150f2510d8d74a01a9dffa2fcaf1ec59050b9b8d6cf5c29ffa32b668f4fa0f01` (`php:8.4-cli`) | Debian 13.8 | 2,746 | 9,561,395 bytes | complete with `memory_limit=128M`; 282 findings block from `high` |
| `wordpress@sha256:5514072bf6fadd563e98959724880fbc0afb99455a8644e878d373aabf7706d5` (`wordpress:latest`) | Debian 13.8 | 3,197 | 10,589,181 bytes | complete with `memory_limit=128M`; 454 block |
| `python@sha256:80f8a540be36b8fb1251fea043e42ce01539c45232e5d7b032d79f9b0dcb3efc` (`python:3.13`) | Debian 13.8 | 4,321 | 14,494,866 bytes | complete with `memory_limit=128M`; 757 block |
| `node@sha256:452a97b71465cc1dfb61eddf8e5f3b6f156bab7de21f37d25d8a61eaccc24844` (`node:22`) | Debian 12.15 | 5,182 | 19,873,925 bytes | complete with `memory_limit=128M`; 987 block. Incomplete with `memory_limit=64M`: more than can be listed |
| `php@sha256:c9d7e608f73832673479770d66aacc8100011ec751d1905ff63fae3fe2e0ca6d` (`php:7.4-apache`) | Debian 11.5, end of service life | 15,273 | 81,285,235 bytes | incomplete: more than can be listed |

- Trivy wrote 3.3 to 5.3 kB for each vulnerability. The report of `node:22` is larger than the 16 MiB
  one bounded run may print, which is why Trivy writes its report to a file of the private directory.
- Reading and decoding a report took 3.3 to 3.8 times its size in PHP memory; the command reserves five
  times. With the default limit of 128 MiB a report of about 24 MiB is read.
- The first scan of an image took 42 to 75 seconds, with the database already in the cache; a repeated
  scan through `kcode` took 2.6 to 3.7 seconds, because Trivy keeps the analysis of a layer in its
  cache. Trivy itself used 0.25 to 0.9 GiB of memory in these runs.
