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
php bin/kcode test
php tests/security-regression.php
php tests/security-orchestrator.php
php tests/security-composer.php
php bin/kcode docs:lint
php -d phar.readonly=0 bin/build-phar.php && php build/kcode.phar --version
```

`php bin/kcode complexity src` lists the methods over the complexity budgets; a change must not add one.

## Rules

- Add no runtime dependency: the `require` of `composer.json` holds PHP only
  ([ADR-002](docs/adr/ADR-002-zero-dependencies.md)).
- Keep PHPStan level 9 and Psalm level 3 clean without a baseline or a suppression, and do not lower a
  gate to make a change pass.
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
