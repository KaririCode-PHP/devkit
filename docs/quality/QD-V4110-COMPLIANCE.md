# QD-V4110-COMPLIANCE: kariricode/devkit

[Handbook](../README.md) · [Technical index](../INDEX.md) · [Security policy](../../SECURITY.md)

Quality record against KaririCode Specification 4.11.0 (§29.4), written from
runs of 2026-12-28 on component version 1.15.0, revision
`16efca5bdeb774e27318a7b917743681fabb0600`: a clean checkout, PHP 8.4.21 on
Linux x86-64, and the tools `kcode init` resolved that day (PHPUnit 12.5.51,
PHPStan 2.4.1, Psalm 6.24.0, PHP-CS-Fixer 3.95.33, Rector 2.9.7). It is the
first quality record of this repository.

The measured revision bundled the manifest of 4.10.3. The signed Specification
4.11.0 (tag `v4.11.0`, commit `21e853c`) was bundled and declared after it, with no
change to the code. The three checks that read the manifest ran again with the new
one: `kcode complexity` and `kcode perf:audit` gave the counts below, and the row of
`kcode spec:check` is from that run.

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 1
(`composer.json`, `extra.kariricode`).

**Status: FAIL.** Every check that runs on Devkit meets its threshold, but two
checks of §29.1 do not run here, one criterion of its static analysis is not
met, and `src/` holds antipatterns of §18. The [divergences](#divergences) are
older than this release.

| Gate (§29.3) | Result | Decided by |
|---|---|---|
| G1: all §29.1 checks pass | FAIL | Mutation testing and the conformance suite do not run; 14 inline type overrides remain |
| G4: ARFA and ASVS levels declared | PASS | `kcode spec:check` |
| G5: no known antipattern (§18) | FAIL | Ten classes of `src/` have `toArray()` or `fromArray()`: see the [divergences](#divergences). The conformance suite of §29.2, which would look for the rest, does not exist |
| G6: the security gate (§24) ends `passed` | PASS | The security rows below |

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `kcode analyse` (`phpstan.neon.dist`) | Level max, no error, no baseline, no inline override | No error, no baseline; 14 `@var` annotations on an expression | Not met |
| Type coverage | `kcode analyse` (`psalm.xml.dist`) | `errorLevel` 1, no error, no baseline | No error in `src/`; types inferred for 99.84% of it | Pass |
| Code style | `kcode cs:fix --check` | `@PER-CS3x0`, no file to fix | 0 of 605 files | Pass |
| Complexity | `kcode complexity src` | The budgets of §13.1, no baseline | 1963 methods, none over a budget | Pass |
| Algorithmic cost | `kcode perf:audit` | No finding | 356 files, 0 findings, 0 accepted | Pass |
| Instruction counts | None | A baseline, when §13.4 requires one | Devkit is not on a request path, and its README states no performance number | Not applicable |
| Unit tests | `kcode test --fail-on-risky --fail-on-warning` | Every suite passes; `failOn*` set | 3043 tests, 14,999 assertions, 1 skipped (native sampling, which needs the Excimer extension that CI installs) | Pass |
| Coverage | `kcode test --coverage`, then `tests/coverage-floor.php` with a floor of 95% | 80% overall, 90% on domain (§19.5) | 95.70% of the lines of `src/`, 9332 of 9751, and at least 94% in each of its directories but `Exception`, at 45.58% (206 of 452); PCOV measures no branch | Pass |
| Mutation | None | MSI of 80% on domain | Not run | Not met |
| Conformance | None | Every rule of §29.2 | Not run | Not met |
| Security | `tests/security-self-scan.php` | Every required provider complete, no blocking finding | Six providers complete, 0 findings, with a policy that blocks from severity `low` | Pass |
| Secrets | `kcode secret:scan`, and with `--self-test` | No finding | 0 findings; self-test ok | Pass |
| Fail-closed suite (§24.2) | `kcode test --group=fail-closed` | Every test passes | 603 tests, 1933 assertions | Pass |
| Specification | `kcode spec:check` | No failed check | 8 passed, 0 warnings, 0 failed, 0 incomplete | Pass |
| Examples (§17.3) | `kcode docs:examples:run` | No failed example | 27 examples: 10 passed, 0 failed, 17 illustrative not run | Pass |
| Links and references | `kcode docs:lint`, `kcode docs:references` | No issue | 97 documents and 40 references, 0 issues | Pass |

No check has a baseline. `resources/quality/coverage-evidence.php` holds the one
suppression, for a method that php-code-coverage marks internal and offers no
public equivalent of ([ADR-021](../adr/ADR-021-devkit-gates-itself.md)).

## Divergences

The ones known on 2026-12-28:

| Rule | State of Devkit | Decision |
|---|---|---|
| Mutation testing (§19.4, §29.1) | Not a gate. Infection loads a mutant only in the process of PHPUnit, and the integration tests start `bin/kcode` as another process | [ADR-021](../adr/ADR-021-devkit-gates-itself.md), [ADR-022](../adr/ADR-022-coverage-of-launcher-processes.md); a target for the classes the unit tests cover is open |
| Conformance suite (§29.2) | `tests/` holds `Unit` and `Integration`, and no `Conformance` | Open |
| No `toArray()` or `fromArray()` (§18, §29.2) | 12 of them in 10 classes of `src/`: `BenchmarkPlan`, `PerformanceEvidence`, `PerformanceFinding`, `PerformancePolicy`, `SteadyPass`, `DependencyReview`, `ReleaseAdmission`, `SecurityFinding`, `SecurityPolicy` and `DockerSettings`. They read a decoded setting or build a JSON document | Open |
| Exceptions built only by named constructors (§8.4, §29.2) | `DevkitException`, `ConfigurationException` and `PerformanceMeasurementException`, kept for existing consumers, are not final; these three and `ToolException` have a public constructor, and `ConfigurationException::invalidOverride()` takes its reason as text | Open |
| No inline type override (§29.1) | 14 `@var` annotations on an expression, in 11 files of `src/`; most type decoded JSON or a file iterator | Open |
| Psalm at `errorLevel` 1 (§29.1) | The bundled scripts, the PHAR builder and the launcher are checked at level 3 | [ADR-026](../adr/ADR-026-devkit-meets-the-specification-gate.md) |
| Cognitive complexity in PHPStan (§29.1) | `kcode complexity` applies the budget with the same scorer; `phpstan.neon.dist` does not load the PHPStan extension | [ADR-040](../adr/ADR-040-first-party-cognitive-complexity.md) |
| Committed locks (§19.6, §32) | Neither `composer.lock` nor `devkit.lock` is committed, so CI resolves the tools on each run | [ADR-019](../adr/ADR-019-ci-security-hardening.md), [ADR-021](../adr/ADR-021-devkit-gates-itself.md) |
| Compatibility tiers (§32.3) | The PHP types carry no tier; the promise covers the command line | [ADR-042](../adr/ADR-042-compatibility-promise.md), proposed |
| JSON and exit status of a check (§26) | `complexity`, `secret:scan`, `config:providers`, `security` and `assure` offer no `--json`, and the `security:*` commands write theirs to a file. A wrong setting in `devkit.php` ends every check but `assure`, `spec:check` and the `security:*` scans with 1, as the README says; §26 keeps 2 for a check that could not complete | Open |
| Composer script names (§29.1) | CI and `AGENTS.md` call `kcode` directly; `composer.json` names its scripts `kcode:*` | Open |

## Reproduction

The commands are the gates of [AGENTS.md](../../AGENTS.md#gates) and
`kcode docs:references`, which neither that list nor CI runs, from a
clean checkout after `composer install` and `php bin/kcode init`, with the
Gitleaks 8.30.1 and Semgrep 1.188.0 that CI pins. A second run, on
`154b8923931c5bb9e250c063add0434cf1ff3c57`, the commit that bundles
Specification 4.11.0, gave the same results with one more document: this record.

CI repeats the gates on every pull request and on `main`, and adds what these
runs left out: the tests with real external tools (`tests/*-real.php`) and the
Valgrind proof of the performance rules. A release publishes only the PHAR that
the CI run of its commit admitted
([ADR-034](../adr/ADR-034-promote-the-admitted-phar.md)).

## Not automated

Open, and not scored (E-006). The decision is added here with the reviewer, the
date and the revision reviewed:

- **G2, the content:** C1–C5 of §17.1 for the docblocks and the guides, the
  README rules of §17.2, and whether each document serves its kind (§17.6).
- **G3:** a manual review for P0 issues.
