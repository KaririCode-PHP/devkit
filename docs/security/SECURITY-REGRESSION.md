# Security regression and acceptance

This document records the regressions of the KaririCode Devkit security roadmap, phase by phase: what
each script checks, the tools and environments it passed with, and what was measured. The regression
of the supply-chain commands (P2) is recorded in [Supply-chain assurance](SUPPLY-CHAIN.md#validation)
and the research experiment (P4) in the
[research record](../research/PHP-SECURITY-RESEARCH.md#p4--semantic-security-research). The acceptance
of each item, with its revision and CI runs, is in the [roadmap status](SECURITY-ROADMAP.md#status).
The commands these regressions were written for (`kcode security:sca`, `security:scan`,
`security:image`, `security:dast` and `assure`) were released in 1.4.0.

## P0 — Integration preflights

Run from a trusted Linux source checkout with PHP 8.4+:

```bash
php tests/security-regression.php
php tests/security-orchestrator.php
```

These dependency-free integration preflights run before Composer in the existing CI quality job and
fail nonzero on any failed check. They use synthetic providers, real direct subprocesses and the
production config, admission, execution, finding, policy and evidence contracts. The pin computed from
`PHP_BINARY` is for tests only. They do not validate a real scanner, hostile-process isolation,
publisher identity or general redaction.

On the reduced tree that closed P0, both scripts passed locally with PHP 8.4.24: 24 foundation checks
and 32 orchestration checks, 56 in all. The checks include invalid documents and digests, clean and
blocking findings, malformed output, missing and duplicate controls, timeout, output overflow,
cancellation, wrong pins, a forged decision and a changed evidence context.

P0 was accepted in the reduced scope that [P0 closure](P0-CLOSURE.md) records, after the existing CI
and Code Quality workflows (PHPUnit, PHPStan, Psalm, style and PHAR among them) passed on its closing
revision; no workflow was added, no gate was lowered and no release is implied. P1 integrated the
actual scanner protocols, the CLI and sanitized reports, with a regression for each provider: the
sections below record them. Of the two capabilities P0 left to later work, supply-chain verification
exists as `kcode security:release` (P2.3 and P2.4, released in 1.4.0), and isolation is still external: the
tools are not sandboxed, and Devkit starts no isolation for an active scan. Repository protection and
the confirmation of the disclosure channel remain maintainer responsibilities.

## P1.1 and P1.2 — Composer provider

```bash
php tests/security-composer.php
php tests/security-composer-real.php "$(realpath "$(command -v composer)")"
```

The first script is a preflight after `composer install`: 36 checks of the adapter, for both lock scopes,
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

Measured on 2026-12-28 on Linux x86-64 with PHP 8.4.21, Composer 2.11.4, Psalm 6.24.0, Gitleaks 8.30.1
and Semgrep 1.188.0. A case is one labeled line, one planted value or one package. The numbers describe
this corpus only: it is small and was written alongside the rules, so they are a regression baseline
and not an estimate of accuracy on other code. The row of `semgrep` is of 2027-01-01, after
[ADR-052](../adr/ADR-052-scanner-rules-read-the-backslash-and-the-digest.md), with the same Semgrep.

| Detector | True positives | False positives | False negatives | True negatives | Precision | Recall |
|---|---|---|---|---|---|---|
| `composer-audit` | 2 | 0 | 0 | 1 | 1.00 | 1.00 |
| `composer-audit-toolchain` | 2 | 0 | 0 | 1 | 1.00 | 1.00 |
| `gitleaks` | 5 | 0 | 2 | 7 | 1.00 | 0.71 |
| `psalm-taint` | 21 | 4 | 7 | 10 | 0.84 | 0.75 |
| `semgrep` | 77 | 2 | 7 | 50 | 0.97 | 0.92 |
| `semgrep-config` | 26 | 1 | 3 | 26 | 0.96 | 0.90 |

Known blind spots and false alarms, each a labeled case that the regression pins:

| Detector | Missed (false negatives) | Reported although safe (false positives) |
|---|---|---|
| `gitleaks` | Low-entropy password; token split across two string literals | none in the corpus |
| `psalm-taint` | `$_SERVER` header; `php://input`; value read back from the database; request object without taint annotations; argument passed to a closure; `mail()` headers; flow masked by a shorter flow into the same sink | Value validated by a regular expression before `exec()`; `urlencode()` in a header; `unserialize()` with `allowed_classes` set to false; `json_encode()` with the HEX flags |
| `semgrep` | TLS verification switched off through a property; MD5 of a PIN (the rule keys on names such as `password`); one-time code taken straight from `rand()`; XML parser options held in a variable; SQL built with `sprintf()`; a Pwned Passwords range query whose method stores the rest of the digest, or stores the digest after the block that holds the query | Column name taken from an allow-list; SHA-256 of a file whose variable name holds `password` |
| `semgrep-config` | Untrusted context in the `script` input of an action; download piped into a shell from an address that holds `&`; ini value taken from the environment | Comparison expression over an untrusted context in a `run` step |

### Execution time

Wall-clock seconds of one `kcode security:scan` in one run of the regression through the source
launcher on 2026-12-08, with Composer 2.8.12, Psalm 6.21.4 and the other versions above. The corpus projects hold three to six PHP source
files and seven to nine configuration files.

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

The run of 2026-12-08 took 63.2 seconds for the whole regression; the six runs of the first five rows of the next
table, on the same machine, took between 55.9 and 64.9 seconds. The providers run one after another,
and the Composer times include the request to packagist.org. These figures say nothing about a large
project.

### Environments

These rows are older than the table above: they were run on the corpus of 2026-12-08, with Composer 2.8.12 and
Psalm 6.21.4 as the base, and "same table" means the table of that day.

| Environment | Result |
|---|---|
| Source launcher (`bin/kcode`), host | 45 of 45 checks |
| PHAR (`build/kcode.phar`), host | 45 of 45 checks |
| Gitleaks 8.25.0 in place of 8.30.1 | 45 of 45 checks, same table |
| Psalm 6.0.0 in place of 6.21.4 | 45 of 45 checks, same table |
| Composer 2.11.3 in place of 2.8.12, source launcher and PHAR | 45 of 45 checks, same table |
| Semgrep 1.100.0 | Not supported: its parser stops at a typed class constant, and the scan ends as `error` |
| Devkit container (`--docker`) | Not supported: the command refuses to run through the container |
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

PHPUnit covers what needs no tool: `ConfigurationScopeTest` for the file selection, the excluded
directories, symbolic links, unsupported names and limits; `SemgrepAdapterTest` for the arguments, the
two rule files and the report checks; `SecurityScanCommandTest` for the command with a stand-in
executable, with the configuration provider and the malformed manifest among its cases.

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
which includes the download of the database (145 MiB, 1.96 GB on disk). The evidence and SARIF files
of the runs are valid against `docs/schema/security-evidence-1.0.schema.json` and the SARIF 2.1.0
schema.

PHPUnit covers what needs no tool: `ImageSelectionTest` for the reference grammar and the
measurement of an archive; `TrivyImageAdapterTest` for the arguments, the report checks, the
normalization and the limits, with report shapes taken from the output of both releases;
`SecurityImageCommandTest` for the command with a stand-in executable, among them the
explicit environment, the empty private working directory, eleven kinds of tool failure and the reports
that are too large to list.

The existing PHAR job of CI runs the regression for both launchers with Trivy 0.77.0, downloaded from
its release and verified by SHA-256, and validates the evidence and SARIF files against their schemas.
Trivy 0.71.1 is validated locally only. The CI runs of the revision are recorded in the
[roadmap status](SECURITY-ROADMAP.md#status).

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

## P3.3 — Authorized application scan

```bash
php tests/security-dast-real.php --zap=<zap.sh> [--kcode=build/kcode.phar] [--report=<directory>] [--java-home=<directory>]
```

`kcode security:dast` has its own regression: it is a separate opt-in command, and the only one that
attacks an application. The script runs a real ZAP against the two disposable applications of
`tests/Fixtures/security-dast`, which it serves on a loopback port with the PHP built-in server. A
second listener stands for another system: its port is the port of the target with one more digit, both
applications link and redirect to it, and it must receive no request in any run. The script needs
Linux, Java 17 or newer and the `pdo_sqlite` extension. It needs no network: nothing leaves the
loopback interface. The guide is
[Opt-in advanced checks](ADVANCED-CHECKS.md#authorized-application-scan-kcode-securitydast).

| Fixture | Expected | Observed with ZAP 2.17.1 |
|---|---|---|
| Application with weaknesses, under a policy that blocks from `high` | the scan completes and fails; the five labeled findings are reported: reflected cross-site scripting (`40012`), SQL injection (`40018`), open redirect (`20019-1`) and a session cookie without `HttpOnly` (`10010`) and without `SameSite` (`10054-1`); the first three are `high` with their CWE; some findings block and some do not; evidence bound to the SHA-256 of the origin; no alert title, description, attack or link in the summary, the evidence or the SARIF report | as labeled; 29 or 30 findings in all |
| Safe application with the same seven routes, under a policy that blocks from `low` | the scan completes and passes; none of the five labeled findings; no finding above `info` | as expected; 6 informational findings |
| The other origin both applications link and redirect to | no request in any run | none |
| No target; no authorization; authorization file that does not exist; authorization under another digest; target the authorization does not list; target on another machine; target given by name | refused before ZAP starts, exit 2, one sentence, no request | as expected |
| Launcher with another SHA-256; installation of another release than declared; release 2.16.1 | not started; refused; refused | as expected |
| Scan with a time limit of 5 seconds | stopped, `timeout`, exit 2, no ZAP process and no private directory left | as expected, after 5.1 to 5.2 seconds |
| Target where nothing listens | `error`, exit 2, no finding, without the message of the tool | as expected, after 14 to 15 seconds |

Observed on these fixtures only: the five labeled findings were reported in every run, and none of them
on the safe application. A finding the fixtures do not label is counted and does not fail the
regression; a labeled finding that is missing does. The application with weaknesses has 24 or 25
findings that are not labeled, from eleven other alerts of ZAP: missing response headers, the
`X-Powered-By` header and the PHP release it names, a form without an anti-CSRF token, three
informational alerts, and two false alarms. The false alarms are a path traversal (`6-5`, confidence
low) on the redirect parameter of a route that opens no file, and a buffer overflow (`30001`) where the
injected statement makes the route answer with an error. The count changes between runs because ZAP
lists a sample of the pages for an alert it raises on many of them. This is not a measure of detection
in general.

Validated on 2026-12-09 with PHP 8.4.21, OpenJDK 17.0.21 and ZAP 2.17.1 on Linux x86-64: 30 of 30
checks through the source launcher and through the PHAR, and once more through the source launcher
with an installation extracted the way the CI step extracts it. The evidence, SARIF and authorization
files of the runs are valid against `docs/schema/security-evidence-1.0.schema.json`, the SARIF 2.1.0
schema and `docs/schema/active-scan-authorization-1.0.schema.json` (`jsonschema` 4.25.1).

| Run on the final working tree | Application with weaknesses | Safe application | Stopped scan | Target that does not answer | Whole run |
|---|---|---|---|---|---|
| Source launcher | 22.4 s | 20.7 s | 5.2 s | 14.6 s | 64 s |
| PHAR | 20.9 s | 20.3 s | 5.1 s | 14.6 s | 62 s |

In earlier runs of 2026-12-08 and 2026-12-09 a scan took 20 to 26 seconds. A scan opened 1,575
connections to the application with weaknesses and 1,816 to 1,835 to the safe one, which has one more
form field. The private directory of a run held 185 MB after a scan.

PHPUnit covers what needs no tool: `LoopbackTargetTest` for the target grammar and for what
belongs to an origin; `ActiveScanAuthorizationTest` for the authorization document, its
admission by digest and its published schema; `ZapDastAdapterTest` for the arguments, the
plan, the environment, the installation checks, the report checks, the normalization and the limits,
with report shapes taken from real ZAP output; `SecurityDastCommandTest` for the command
with a stand-in launcher, among them the explicit environment, the time limit, twelve kinds of run
that give no admissible report, the reports that name another site, and that no other command and no
other source file can start the scan.

### Measurements outside the regression

Two properties were measured once by hand on 2026-12-09, because the measurement needs an unprivileged
network namespace, which the CI runners do not allow.

- **No packet outside the loopback interface.** `kcode security:dast` ran from the PHAR with ZAP 2.17.1
  against each fixture in a network namespace whose only route to other networks is a dummy interface,
  with a packet counter and a packet capture on it. Both scans gave their expected result. The
  interface sent 0 packets during each scan, and 2 packets for the two control datagrams sent after
  it, which shows that the counter works.
- **Listening sockets on the loopback only.** Sampled every 0.4 seconds during those scans, the
  namespace held the sockets of the application, of the other origin and three sockets of the Java
  process of ZAP, all on `127.0.0.1`.

After scans outside the namespace, the home directory of the user held no file of ZAP or Java that was
not there before, and `/tmp` held no directory of the run. Before `user.home` and `java.io.tmpdir`
were set, the same check found preference files of ZAP below `~/.java` and a `hsperfdata` directory in
`/tmp`.

The existing PHAR job of CI runs the regression for both launchers with ZAP 2.17.1, downloaded from its
release and verified by SHA-256, with the Java 17 of the runner, and validates the evidence, SARIF and
authorization files against their schemas. The CI runs of the revision are recorded in the
[roadmap status](SECURITY-ROADMAP.md#status).

## P5 — Unified assurance run and consumer acceptance

```bash
php bin/kcode test --filter='AssurancePlanTest|AssuranceSummaryTest|AssureCommandTest'
php tests/assurance-consumer-real.php [--kcode=build/kcode.phar] [--project=<library|symfony-app>] [--runs=<1-20>] [--docker] [--report=<directory>]
python3 tests/json-schema-check.py docs/schema/assurance-summary-1.0.schema.json <assurance.json>...
```

The PHPUnit classes cover [`kcode assure`](../CLI.md#unified-assurance-run) without a real
tool: `AssurancePlanTest` for the two profiles and the settings of `devkit.php`,
`AssuranceSummaryTest` for the decision, the summary and its verification, and
`AssureCommandTest` for the command with stand-in tools: every exit status of every
control, missing tools, missing scan inputs, refused settings and arguments, the files of an evidence
directory, every refusal of the verification and the container mode.

`tests/assurance-consumer-real.php` is the consumer acceptance. It writes the two reference projects
of `tests/Fixtures/consumers` into a temporary directory and takes each one through Devkit as its
owner would, with the real tools. It needs Linux, Git, a `composer` on the `PATH` and network access
to packagist.org and GitHub, for packages and advisories; `--docker` also needs Docker with Compose
v2. It changes nothing outside its temporary directory, apart from the Composer cache and, with
`--docker`, the Devkit image when it has to be built; it removes its containers and an image it built.

| Reference project | Content |
|---|---|
| `library.txtar` | A standalone Composer library that requires only PHP: one value object and its tests. Its lock is not committed. Its `devkit.php` removes the `dependencies` control, see the [limits](../ADOPTION.md#limits-and-unsupported-environments). |
| `symfony-app.txtar` | A Symfony 7.4 application: a kernel with the framework bundle, one controller, one route, a unit test and a test that boots the kernel. Its lock is committed. No `devkit.php`. |

For each project the checks cover:

- installation: `composer install`, then `kcode init`, which installs the toolchain and leaves a clean
  checkout;
- the earlier commands on their own: `cs:fix --check`, `analyse`, `test`, and `security` for the
  application;
- the plan of the `standard` profile, the `fast` profile and the `standard` profile, with the optional
  scan shown as unavailable;
- the evidence export with the security scan under owner documents that pin the Composer of the
  machine by SHA-256 (the toolchain audit for both projects, the project audit for the application),
  the content of the summary, its verification outside the project, and its refusal for another state
  of the source, without the owner documents and after a change to the SARIF file;
- real findings: a style violation and a failing test fail the run exactly as they fail their own
  command;
- a policy of the project: a required control whose tool is not installed makes the run incomplete,
  the same control as an optional one is shown and does not block, and a profile with seven controls
  and an argument (tests of one suite, complexity, architecture, documentation, secrets) passes,
  exports the architecture and knowledge reports and verifies.

For the library there are five more checks with a real vulnerable dependency (`erusev/parsedown`
1.6.4): the dependency audit and the security scan of the run both fail, the summary names no package
and repeats no advisory text, the failed summary verifies with exit 1, and the project is restored.
With `--docker` there are three more checks for each project: the container starts, the `standard`
profile passes through it with `execution` recorded as `docker`, and that summary verifies on the
host.

### Environments of the consumer acceptance

| Environment | Result |
|---|---|
| Source launcher (`bin/kcode`), host, both projects | 50 of 50 checks |
| PHAR (`build/kcode.phar`), host and Devkit container (`--docker`), both projects | 56 of 56 checks |

Versions of the runs of 2026-12-09 on Linux x86-64: PHP 8.4.21 and Composer 2.8.12 on the host,
PHP 8.4.28 and Composer 2.11.3 in the Devkit container, Git 2.43.0, Docker 29.0.0 with Compose
v2.40.3. Toolchain as `kcode init` resolved it: PHP-CS-Fixer 3.95.33, PHPStan 2.4.0, Psalm 6.21.4
and PHPUnit 12.5.48. The application resolved `symfony/config` 7.4.24,
`symfony/dependency-injection` 7.4.25, `symfony/framework-bundle` 7.4.24, `symfony/http-foundation`
7.4.25, `symfony/http-kernel` 7.4.25 and `symfony/routing` 7.4.24. The 12 summaries the runs kept
with `--report`, two of them from the container, are valid against
`docs/schema/assurance-summary-1.0.schema.json` (`jsonschema` 4.25.1).

The runs were made in a private mount namespace whose `resolv.conf` named another resolver, as for
the [unified scan](#environments), and with a Composer home and cache of their own, so that no
credential and no setting of the machine took part. Nothing else differed from a plain run.

### Runtime overhead

The script times three ways to run the same controls of a profile: the earlier commands one by one,
one `kcode assure` run, and one `kcode assure --evidence` run for a declared source without the
security scan. In the runs of 2026-12-09 each way was repeated 5 times in alternating order. The
table gives the medians and, in parentheses, the difference to the commands one by one. The last
column is the launcher process alone (`kcode assure --plan`): the unified run starts one more of
them than the commands.

| Project | Profile | Launcher, execution | Commands one by one | Unified run | Unified run with its summary | Launcher alone |
|---|---|---|---|---|---|---|
| Library | `fast` | Source launcher, host | 2.45 s | 2.46 s (+0.01 s) | 2.47 s (+0.02 s) | 55 ms |
| Library | `standard` | Source launcher, host | 2.64 s | 2.71 s (+0.08 s) | 2.69 s (+0.05 s) | 53 ms |
| Symfony application | `fast` | Source launcher, host | 2.73 s | 2.80 s (+0.07 s) | 2.75 s (+0.02 s) | 50 ms |
| Symfony application | `standard` | Source launcher, host | 3.94 s | 3.90 s (-0.03 s) | 3.96 s (+0.03 s) | 54 ms |
| Library | `fast` | PHAR, host | 2.48 s | 2.49 s (+0.01 s) | 2.54 s (+0.06 s) | 47 ms |
| Library | `standard` | PHAR, host | 2.66 s | 2.69 s (+0.03 s) | 2.71 s (+0.04 s) | 44 ms |
| Library | `standard` | PHAR, Devkit container | 3.25 s | 3.45 s (+0.20 s) | 3.40 s (+0.15 s) | 50 ms |
| Symfony application | `fast` | PHAR, host | 2.70 s | 2.75 s (+0.05 s) | 2.75 s (+0.05 s) | 64 ms |
| Symfony application | `standard` | PHAR, host | 4.04 s | 4.04 s (+0.00 s) | 3.95 s (-0.08 s) | 56 ms |
| Symfony application | `standard` | PHAR, Devkit container | 5.07 s | 5.22 s (+0.14 s) | 5.02 s (-0.06 s) | 52 ms |

Over the 10 rows the unified run differs from the commands one by one by -0.03 s to +0.20 s, with a
median of +0.04 s, and the run with its summary by -0.08 s to +0.15 s, with a median of +0.04 s. The
launcher alone takes 44 ms to 64 ms. What the unified run adds by construction is that one process
and, with `--evidence`, one summary written and checked, and the medians agree with a cost of that
order. The two largest differences of the unified run, +0.20 s and +0.14 s, are the two container
rows. The differences below zero show the run-to-run variation these numbers carry. An earlier
series of the same day, timed in the same way, had a wider spread in the `standard` profile of the
application, from -0.40 s to +0.90 s. That profile is the only one here whose dependency audit sends
a request to packagist.org on every run, so its times also depend on the network.

The first use of the container runtime is not in the table. Building the Devkit image and installing
the toolchain inside it took 11 min 9 s once, on 2026-12-09.

### Not covered

- Laravel and other frameworks, macOS and Windows, container CLIs other than Docker, and private
  package repositories.
- A project with root tool configurations (`root_configs`) or with a committed `devkit.lock`.
- The CI of a consumer project: the [CI example](../CI.md#unified-assurance-run-in-ci) follows
  the step the existing PHAR job of this repository runs on itself, which is the `fast` profile with
  `--evidence`, the verification of that summary and its validation against the schema.
- `mutation`: no reference project installs Infection, so the control was validated only as
  unavailable, required and optional.
