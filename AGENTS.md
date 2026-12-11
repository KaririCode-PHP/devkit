# AGENTS.md

Instructions for coding agents that change KaririCode Devkit itself. People start at the
[README](README.md); the [technical index](docs/INDEX.md) lists the decisions and specifications.

## Project

`kcode` is a PHP 8.4 command-line tool with no runtime dependency, distributed as a PHAR and as a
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
php bin/kcode secret:scan
php bin/kcode docs:lint
php bin/kcode docs:examples:run
php bin/kcode test --fail-on-risky --fail-on-warning
php tests/security-regression.php
php tests/security-orchestrator.php
php tests/security-composer.php
php -d phar.readonly=0 bin/build-phar.php && php build/kcode.phar --version
```

The bundled scripts, the PHAR builder and the launcher are outside `src/`; CI checks them with the
generated configurations.

```bash
php bin/kcode run phpstan analyse --configuration=.kcode/phpstan.neon --no-progress resources/quality bin/build-phar.php bin/kcode
php bin/kcode run psalm --config=.kcode/psalm.xml --no-progress resources/quality bin/build-phar.php bin/kcode
php bin/kcode run php-cs-fixer fix --config=.kcode/php-cs-fixer.php --dry-run --diff resources/quality bin/build-phar.php bin/kcode
php bin/kcode run rector process --config=.kcode/rector.php --dry-run resources/quality bin/build-phar.php bin/kcode
```

CI runs the tests with `--coverage` and pcov; without pcov or Xdebug, the test of `coverage:evidence` is
skipped. The coverage counts the `bin/kcode` processes the integration tests start
([ADR-022](docs/adr/ADR-022-coverage-of-launcher-processes.md)), and CI fails when it is under 95% of
the lines of `src/`:

```bash
php bin/kcode test --coverage --fail-on-risky --fail-on-warning
php tests/coverage-floor.php .kcode/build/clover.xml 95
```

The complexity budgets have no baseline: a method over a budget fails the gate, so split it in the
change that makes it.

## Rules

- Add no runtime dependency: the `require` of `composer.json` holds PHP only
  ([ADR-002](docs/adr/ADR-002-zero-dependencies.md)).
- Keep PHPStan level 9 and Psalm level 3 clean without a baseline or a suppression, and do not lower a
  gate to make a change pass. The suppressions that exist mark code that does on purpose what Psalm
  forbids, with the reason beside each: `ForbiddenCode` on the `shell_exec` binary lookups, and
  `InternalMethod` on `testsPerLine()` in `resources/quality/coverage-evidence.php`, which reads data
  that php-code-coverage marks internal and that no public API of it gives
  ([ADR-021](docs/adr/ADR-021-devkit-gates-itself.md)). Do not add another to make a change pass.
- Give every behavior change its tests and update the documentation it affects in the same change.
- Write code, comments, documentation and commit messages in English; commits follow Conventional
  Commits.
- Mark a feature that is in no release "(unreleased)" in the documentation, and add it to the
  Unreleased section of `CHANGELOG.md`.
- Record a consequential decision as an ADR in `docs/adr/`. An accepted ADR is not edited; only its
  status line changes.
- Do not change the version in `src/Core/Devkit.php`, create a tag or publish a release without the
  maintainer: a version change merged into `main` publishes a release.
- The `tests/*-real.php` scripts need network access and pinned external tools; the PHPUnit suite needs
  neither.
- Never point `security:image` or `security:dast` at a target you are not authorized to scan.
