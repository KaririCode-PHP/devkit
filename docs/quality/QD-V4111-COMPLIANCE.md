# QD-V4111-COMPLIANCE: kariricode/devkit

[Handbook](../README.md) · [Technical index](../INDEX.md) · [Security policy](../../SECURITY.md)

Quality record of component version 1.16.1 against KaririCode Specification 4.11.1 (§29.4). [CI run 52851399770](https://github.com/KaririCode-PHP/devkit/actions/runs/52851399770)
measured it on 2026-12-30, on revision `1093e32a610e44dd0700b9f0ab20d23c3c32f8ca`: PHP 8.4.29 on
`ubuntu-24.04`, PCOV 1.0.12 and the tools of the committed locks (PHPUnit 12.5.52, PHPStan 2.4.1, Psalm 6.24.0,
PHP-CS-Fixer 3.95.33, Rector 2.9.8, Infection 0.35.10). CI checks out the merge of that revision with `main`, which has
the same files.

One commit follows that revision. It adds this record and changes no other file.

1.16.1 was not published. Its changes are in 2.0.0, which has [a record of its own](QD-V4120-COMPLIANCE.md).

**Standards:** Specification 4.11.1; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

**Historical CI results only.** Release admission was not established. This is the first release that meets G1 and G5: the
[record of 1.15.0](QD-V4110-COMPLIANCE.md) said FAIL for both, and 1.16.0 was published without a record.

| Gate (§29.3) | Result | Decided by |
|---|---|---|
| G1: all §29.1 checks pass | PASS | Each row [below](#gates-291) |
| G4: ARFA and ASVS levels declared | PASS | `kcode spec:check` |
| G5: no known antipattern (§18) | PASS | The conformance suite, and [a reviewer](#not-automated) for the rows of §18 that no test decides |
| G6: the security gate (§24) ends `passed` | NOT VERIFIED | Self-scan only. No independent receipt is established here. |

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | Level max, no error, no baseline, no inline override | No error in `src/`, the bundled scripts, the PHAR builder and the launcher; no baseline, no inline override | Pass |
| Type coverage | `composer psalm` | `errorLevel` 1, no error, no baseline | No error in the same files; types inferred for 99.9966% of them; two [suppressions](#suppressions) | Pass |
| Code style | `composer cs-check` | `@PER-CS3x0`, no file to fix | 0 of 993 files | Pass |
| Complexity | `composer complexity`, and the cognitive rule in `composer phpstan` | The budgets of §13.1, no baseline | 2,370 methods of `src/`, none over a budget. The scripts meet the same budgets; the builder and the launcher have no method or named function to measure | Pass |
| Algorithmic cost | `composer perf-audit` | No finding | 690 files of `src/`, 0 findings, 0 accepted; none in the scripts either | Pass |
| Instruction counts | None | A baseline, when §13.4 requires one | Devkit is not on a request path, and its README states no performance number | Not applicable |
| Unit tests | `composer test` | Every suite passes; `failOn*` set | 3,535 tests, 68,722 assertions, none skipped | Pass |
| Coverage | `kcode test --coverage`, then `tests/coverage-floor.php` with a floor of 95% | 80% overall, 90% on domain (§19.5) | 98.96% of the lines of `src/`, 10,353 of 10,462, all of it taken as domain. PCOV measures no branch | Pass |
| Mutation | `composer mutation`; CI [divides](../MUTATION.md#devkit-self-testing) the same campaign over six runners | MSI and covered MSI of 80% on domain | MSI 91.13% and covered MSI 92.06% over all of `src/`. Of 15,824 mutants, 14,399 were killed, 22 ended in a syntax error, 1,214 escaped, 160 have no covering test and 29 reached the time limit; the last three groups count as not detected | Pass |
| Conformance | `composer test-conformance` | Every rule of §29.2 | 30 tests, 51,824 assertions; four rules have [no test](#rules-without-a-test) | Pass |
| Security | `composer security`, `tests/security-self-scan.php` | Every required provider complete, no blocking finding | Six providers complete, 0 findings, with a policy that blocks from severity `low` | Pass |
| Secrets | `kcode secret:scan`, and with `--self-test` | No finding | 0 findings; self-test ok | Pass |
| Fail-closed suite (§24.2) | `kcode test --group=fail-closed` | Every test passes | 650 tests, 2,039 assertions | Pass |
| Specification | `kcode spec:check` | No failed check | 8 passed, 0 warnings, 0 failed, 0 incomplete | Pass |
| Examples (§17.3) | `kcode docs:examples:run` | No failed example | 27 examples: 10 passed, 0 failed, 17 illustrative not run | Pass |
| Links and references | `kcode docs:lint`, `kcode docs:references` | No issue | 103 documents and 41 references, 0 issues | Pass |

No check has a baseline.

### Suppressions

§29.1 admits both, each for a limitation of the tool:

| Finding | Where | Reason |
|---|---|---|
| `InternalMethod` | `resources/quality/coverage-evidence.php` | php-code-coverage marks the method internal and offers no public equivalent ([ADR-021](../adr/ADR-021-devkit-gates-itself.md)) |
| `UnresolvableInclude` | `bin/kcode`, `resources/quality/complexity.php`, `resources/quality/coverage-evidence.php` | Psalm cannot follow an include whose path is known at run time only ([ADR-047](../adr/ADR-047-scripts-meet-the-gate.md)) |

### Rules without a test

The conformance suite has no test for four rules of §29.2. A [reviewer](#not-automated) decided the first three:

- no exception for an expected outcome;
- no `catch` that fails open on a security path; the fail-closed suite tries the behavior;
- no primitive obsession on public APIs;
- connascence of name or type only across package APIs. Devkit has no PHP API
  ([ADR-045](../adr/ADR-045-php-types-are-internal.md)), so this rule has no subject.

The suite holds the scripts to the budgets of complexity; `composer complexity` holds `src/` to them.
Its test of global state looks for static storage and for `global`. It does not look for `$GLOBALS`, which `src/` does not
use.

### How three rules apply here

- **C2 to C5 of §17.1** describe public types. Devkit has none ([ADR-045](../adr/ADR-045-php-types-are-internal.md)): its
  reference is the command line. Each type still says in its first sentence what it is for.
- **Primitive obsession (§18)** is a rule on public APIs in §29.2. Devkit applies it inside `src/` as well: a
  digest, the Git revision of the source and the run id of a scan have a type of their own, and a value of a closed set
  is an enum.
- **Magic numbers (§18).** Two kinds of literals stay where they are used: the exit statuses of a command, which §26
  defines as digits, and the versions of a scanner that bound its support or its exit statuses. An index, a count,
  a rank, a factor between units, and a value that stands once under its name, such as the code of an exception class or
  the schema version of a document, do not count here.

## What 1.15.0 left open

The divergences of the previous record are resolved, except this one:

| Rule | State of Devkit | Decision |
|---|---|---|
| JSON and exit status of a check (§26) | `secret:scan` and `security` offer no `--json`; `security:sca` prints its JSON without the option, and the other `security:*` commands write theirs to a file. A wrong setting in `devkit.php`, or a file that a command cannot read or write, ends most commands with 1, as the README says, and so does a `docs:*` command that cannot complete; §26 keeps 2 for that | Open: they change what the command line promises ([ADR-042](../adr/ADR-042-compatibility-promise.md)), so they belong in a minor version. Issue [#123](https://github.com/KaririCode-PHP/devkit/issues/123) tracks them |

§26 is a rule on command lines. It is not a check of §29.1 nor an antipattern of §18, so it does not change G1 or G5.

## Reproduction

The CI run above repeats every row but `kcode docs:references`, which was measured on the same revision with the same
locks. It runs the steps of `composer security` one by one; `composer validate` and the audit of `composer.lock` run in
the workflow `Code Quality`. CI runs `secret:scan --self-test` with the PHAR it builds. The commands need a clean
checkout, `composer install`, `php bin/kcode init`, and for `composer security` the Gitleaks 8.30.1 and Semgrep 1.188.0
that CI pins. CI adds the tests with real external tools (`tests/*-real.php`) and the Valgrind proof of the performance
rules.

## Not automated

An independent reviewer decided both gates on 2026-12-30, on revision `1093e32a610e44dd0700b9f0ab20d23c3c32f8ca`. The
reviewer is an AI agent (Claude). It wrote nothing of `src/`; several sentences of this release, and two arguments in
`tests/Conformance/BundledScriptsTest.php`, are its proposals, which the author took over.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | The README read against §17.2, and the documents changed since 1.16.0 against the source; the sentences on behavior tried in 1.16.0 and in this release, or read against the code |
| G3: a manual review for P0 issues | Accepted, no P0 | The changes of the source, the scripts and the documents since 1.16.0 read; the suite and the short gates run again, and `composer security` on `bc5a4ce`, which has the same source; both versions compared, on earlier revisions of this release, on 8,620 random security commands, on 8,889 calls of the `docs:*` commands and on 3,984 calls with a file or a directory absent or unreadable |

The reviewer also decided the rows of §18 that no test decides, and accepted each one.

It took six rounds. The first five accepted G3 and rejected G2, for sentences that were not true of the revision they
judged. The first also rejected seven docblocks that did not say what their type is for (C1), and the first two rejected
rows of §18: arrays as return types, literals without a name, primitive obsession and exceptions for expected outcomes.
The sixth rejected both gates on `bc5a4ce`: a test that is new in this release could replace the tools in the `.kcode/`
of a checkout with stand-ins that always pass, and ADR-047 and the changelog held sentences that were not true. It
accepted the revision above, which holds its corrections and no other change.

The reviewer took the mutation campaign, the performance proof, the PHAR build and the scanner jobs from CI. It did not
run Trivy, ZAP, OpenGrep, `gh attestation` or `perf:profile` with the real extension, and did not check macOS, nor PHP 8.5
beyond one function.
