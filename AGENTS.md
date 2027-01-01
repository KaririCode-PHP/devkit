# AGENTS.md

Instructions for coding agents that change KaririCode Devkit itself. People start at the
[README](README.md); the [technical index](docs/INDEX.md) lists the decisions and specifications.

## Project

`kcode` is a PHP 8.4 command-line tool with one official runtime package, distributed as a PHAR and as a
Composer package. The launcher is `bin/kcode`, the source is in `src/` (its layers are described in
[Architecture](docs/ARCHITECTURE.md)), the scripts it bundles are in `resources/`, and the tests are in
`tests/`.

## Set up

```bash
composer install
php bin/kcode init
```

## Gates

Run all of them before you propose a change; CI runs the same ones.

```bash
php bin/kcode cs:fix --check
php -d default_socket_timeout=600 bin/kcode analyse
php bin/kcode rector
php bin/kcode complexity src
php bin/kcode perf:audit
php bin/kcode secret:scan
php bin/kcode docs:lint
php bin/kcode docs:examples:run
php bin/kcode spec:check
php bin/kcode test --group=fail-closed
php bin/kcode test --fail-on-risky --fail-on-warning
php tests/security-regression.php
php tests/security-orchestrator.php
php tests/security-composer.php
php tests/performance-proof.php   # Valgrind; about three minutes
php -d phar.readonly=0 bin/build-phar.php && php build/kcode.phar --version
```

`kcode analyse`, `kcode test` and `kcode cs:fix` run the configurations committed at the root
(`devkit.php` sets `root_configs`), which cover the bundled scripts, the PHAR builder and the launcher with
`src/` ([ADR-047](docs/adr/ADR-047-scripts-meet-the-gate.md)). CI also checks those three with the configurations
that `kcode init` generates, the only ones of Rector:

```bash
php bin/kcode run psalm --config=.kcode/psalm.xml --no-progress resources/quality bin/build-phar.php bin/kcode
php bin/kcode run rector process --config=.kcode/rector.php --dry-run resources/quality bin/build-phar.php bin/kcode
```

The Psalm command needs the Excimer extension, whose classes `resources/quality/perf-profile.php` uses. Without it Psalm
reports them as undefined and ends with 2.

The security gate audits both locks, scans for secrets, runs the `fail-closed` tests and scans the committed tree with
the six providers of `kcode security:scan`. It needs a clean checkout and, on the `PATH`, the releases of Gitleaks and
Semgrep that [ci.yml](.github/workflows/ci.yml) pins:

```bash
composer security
```

`composer.lock` and `devkit.lock` are committed. Update a lock in a change of its own, with the steps in
[Building](docs/BUILDING.md#update-a-lock).

CI runs the tests with `--coverage` and pcov; without pcov or Xdebug, the test of `coverage:evidence` is
skipped. The coverage counts the `bin/kcode` processes the integration tests start
([ADR-022](docs/adr/ADR-022-coverage-of-launcher-processes.md)), and CI fails when it is under 95% of
the lines of `src/`:

```bash
php bin/kcode test --coverage --fail-on-risky --fail-on-warning
php tests/coverage-floor.php .kcode/build/clover.xml 95
```

PCOV counts no branch. CI counts them with Xdebug and fails when a directory of `src/` is under 90% (since 2.0.0). To
count them yourself, install Xdebug, commit the change and run the command below. It measures one test file at a time
and keeps each result in the store, so after an interruption the same command goes on where it stopped
([ADR-051](docs/adr/ADR-051-branches-counted-in-parts.md)):

```bash
php tests/branch-coverage.php --jobs=4 --store=build/branch-coverage --report=build/branch-coverage.json
```

The complexity budgets have no baseline: a method over a budget fails the gate, so split it in the
change that makes it.

## Rules

- Add no other runtime package: only the official interfaces in `kariricode/contract` are allowed
  ([ADR-033](docs/adr/ADR-033-official-exception-contract.md)).
- Keep PHPStan `level: max` and Psalm `errorLevel="1"` clean without a baseline or a suppression, and do
  not lower a gate to make a change pass ([ADR-026](docs/adr/ADR-026-devkit-meets-the-specification-gate.md)).
  Type a decoded value where it is read, with `Decoded` or a typed reader of `DevkitConfig`, instead of a
  cast or an annotation. Two suppressions exist: `InternalMethod` on `testsPerLine()` in
  `resources/quality/coverage-evidence.php`, which reads data that php-code-coverage marks internal and
  that no public API of it gives ([ADR-021](docs/adr/ADR-021-devkit-gates-itself.md)), and
  `UnresolvableInclude` in `psalm.xml.dist`, for the three files that load a file whose path is known at
  run time only ([ADR-047](docs/adr/ADR-047-scripts-meet-the-gate.md)). Do not add another to make a
  change pass.
- Return a typed object, not an array with named fields, and use an enum for a closed set
  ([Architecture](docs/ARCHITECTURE.md)). Mark each PHP type `@internal` and say in one sentence what it is for.
- Keep `kcode spec:check` passing, and map a security requirement you claim in `SECURITY.md` to the test
  that verifies it. A test that injects a fault into a security path and expects a denial belongs to the
  PHPUnit group `fail-closed`.
- Give every behavior change its tests and update the documentation it affects in the same change.
- Write code, comments, documentation and commit messages in English; commits follow Conventional
  Commits.
- Mark a feature that is in no release "(unreleased)" in the documentation, and add it to the
  Unreleased section of `CHANGELOG.md`.
- Record a consequential decision as an ADR in `docs/adr/`. An accepted ADR is not edited; only its
  status line changes.
- Do not change the version in `src/Core/Devkit.php`, create a tag or publish a release without the
  maintainer: a version change on `main` and the signed tag `vX.Y.Z` on it publish a release
  ([ADR-029](docs/adr/ADR-029-release-from-a-signed-tag.md)).
- The `tests/*-real.php` scripts need network access and pinned external tools; the PHPUnit suite needs
  neither.
- Never point `security:image` or `security:dast` at a target you are not authorized to scan.
