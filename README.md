# KaririCode DevKit

[![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php)](https://www.php.net/)
[![CI](https://github.com/KaririCode-PHP/devkit/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/devkit/actions/workflows/ci.yml)
[![MIT](https://img.shields.io/badge/License-MIT-green)](LICENSE)

**One PHP quality toolchain, one CLI, reproducible project-owned quality policies.**

KaririCode DevKit (`kcode`) provisions PHPUnit, PHPStan, Psalm, PHP-CS-Fixer, Rector and additional Composer tools into each project's isolated `.kcode/` directory. Run them on the host or in a generated PHP container. Avoid duplicating QA dependencies, tool configuration and Docker scaffolding across components.

[Install](#installation) · [Quick start](#quick-start) · [Commands](#commands) · [Documentation](docs/README.md)

> Version boundary: shared quality commands, evidence and experimental mutation orchestration are introduced in **1.3.0**. Verify that the [v1.3.0 release](https://github.com/KaririCode-PHP/devkit/releases/tag/v1.3.0) and its checksum asset are published before installation. A source build's version is not proof of release availability.

## How it works

```mermaid
flowchart LR
    A["PHP project"] --> K["kcode"]
    C["composer.json + devkit.php + devkit.lock"] --> K
    K --> D["Generated .kcode"]
    D --> T["Composer tools"]
    D --> F["Tool configs"]
    D --> X["Docker definition"]
    T --> E{"Execution mode"}
    F --> E
    E -->|Host| H["Local PHP"]
    E -->|Docker| I["PHP container"]
    X --> I
    H --> R["Reports and exit codes"]
    I --> R
```

The PHAR is a lightweight launcher, not a bundle of PHPUnit or other QA binaries. Composer installs tools into .kcode/vendor. DevKit owns reusable mechanisms; consumers own tests, thresholds, baselines and release criteria.

## Installation

PHP 8.4+, Composer 2.x and network access for initial installation. Docker with Compose v2 is optional. Python 3.10+ is needed only for host evidence commands.

Linux / WSL2, verify the published 1.3.0 release and checksum first:

```bash
set -e
curl -fsSLo kcode.phar https://github.com/KaririCode-PHP/devkit/releases/download/v1.3.0/kcode.phar
curl -fsSLo kcode.phar.sha256 https://github.com/KaririCode-PHP/devkit/releases/download/v1.3.0/kcode.phar.sha256
sha256sum -c kcode.phar.sha256
sudo install -m 0755 kcode.phar /usr/local/bin/kcode
kcode --version
```

Alternatively: `composer global require kariricode/devkit:1.3.0` (add the global bin directory to PATH). See [Releases](docs/RELEASES.md) for upgrading safely.

## Quick start

```bash
git clone https://github.com/KaririCode-PHP/dotenv.git
cd dotenv
composer install
kcode init
kcode quality
```

For a new Composer project, create source and test directories and PSR-4 mappings first; then run `kcode init --config`. Use `kcode init --lock` to pin the resolved toolchain. Legacy projects should preview migration with `kcode migrate --dry-run --keep-configs`. See [Adoption](docs/ADOPTION.md).

```bash
kcode up
kcode --docker quality
kcode exec php -v
kcode down
```

| Commit | Generated locally |
|---|---|
| composer.json and project lock where appropriate | .kcode/composer.json |
| devkit.php and devkit.lock | .kcode/vendor |
| tests, intentional root configs | .kcode/docker and .kcode/build |

Set root_configs to true to prefer committed root tool configs. See [Configuration](docs/CONFIGURATION.md).

## Commands

| Goal | Command |
|---|---|
| Provision tools | kcode init |
| Standard quality checks | kcode quality |
| Tests / coverage | kcode test / kcode test --coverage |
| PHPStan and Psalm | kcode analyse |
| One tool | kcode run phpstan analyse |
| Check / fix style | kcode cs:fix --check / kcode cs:fix |
| Preview / apply refactoring | kcode rector / kcode rector --fix |
| Dependency audit | kcode security |
| Extra installed tool | kcode run infection --help |
| Preview migration | kcode migrate --dry-run |
| Clean generated reports | kcode clean |

The standard quality pipeline runs style, PHPStan, Psalm and PHPUnit. It does **not** implicitly run mutation testing, complexity, secret scanning, SBOM or certification. Compose those gates explicitly. [Full CLI reference](docs/CLI.md).

## Shared quality and evidence (1.3.0+)

```mermaid
flowchart LR
    P["PHPUnit JUnit and coverage"] --> E["Evidence validation"]
    I["Infection reports"] --> E
    E --> Q["Inventory and review queue"]
    E --> H["Test hotspots and audit"]
    T["Mutation event trace"] --> W["Measured runtime plan"]
    W --> S["Independent shards"]
    S --> A["Diagnostic aggregate"]
    I --> A
```

Version 1.3.0 introduces complexity, secret:scan, sbom, coverage:evidence and evidence. Experimental mutation orchestration compares independent partitions with the existing full-run reference. A passing diagnostic is not full acceptance.

- [Shared quality and evidence](docs/EVIDENCE.md)
- [Mutation testing](docs/MUTATION.md)
- [Consumer migration](docs/quality/shared-quality-migration.md)

## Documentation

| Guide | Purpose |
|---|---|
| [Handbook](docs/README.md) | Task-oriented navigation |
| [Architecture](docs/ARCHITECTURE.md) | Components and lifecycle |
| [Configuration](docs/CONFIGURATION.md) | Overrides and locking |
| [CLI](docs/CLI.md) | Commands and options |
| [Docker](docs/DOCKER.md) | Container runtime |
| [CI](docs/CI.md) | Reproducible gates |
| [Adoption](docs/ADOPTION.md) | New and existing projects |
| [Troubleshooting](docs/TROUBLESHOOTING.md) | Diagnose failures |
| [Building](docs/BUILDING.md) / [Releases](docs/RELEASES.md) | Artifact verification |
| [Technical index](docs/INDEX.md) | Specifications and ADRs |

## Contributing

```bash
composer install
php bin/kcode init
php bin/kcode quality
php -d phar.readonly=0 bin/build-phar.php
php build/kcode.phar --help
# Development builds with evidence support:
php build/kcode.phar --no-docker evidence self-test
```

Use English Conventional Commits and validate the exact candidate before submitting a PR. See [CHANGELOG](CHANGELOG.md) and [MIT License](LICENSE). Part of the [KaririCode Framework](https://kariricode.org).
