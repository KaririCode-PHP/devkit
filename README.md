# KaririCode Devkit

[![CI](https://github.com/KaririCode-PHP/devkit/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/devkit/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/devkit)](https://packagist.org/packages/kariricode/devkit)
[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)

Provisions PHPUnit, PHPStan, Psalm, PHP-CS-Fixer and Rector into each project's `.kcode/` and runs them through one CLI.

`kcode` installs the tools with Composer, generates their configuration and
runs them on the host or in a generated PHP container, so a project needs no QA
packages in `require-dev`, no tool configuration files and no Docker
scaffolding of its own. Devkit is a standalone product: it works with any
Composer project and requires no KaririCode Framework package.

## Contents

- [Status](#status)
- [Overview](#overview)
  - [Engineering assurance vision](#engineering-assurance-vision)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Commands](#commands)
- [Independent consumers and policies](#independent-consumers-and-policies)
- [Knowledge and documentation pipeline](#knowledge-and-documentation-pipeline)
- [Shared quality and evidence](#shared-quality-and-evidence)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Status

The latest release is
[1.3.1](https://github.com/KaririCode-PHP/devkit/releases/tag/v1.3.1). The
`main` branch also holds work that no release contains yet, marked
"(unreleased)" throughout the documentation:

- `kcode assure`, which runs the selected controls as one decision;
- the security commands `security:sca`, `security:scan`, `security:image`,
  `security:dast`, `security:dependencies` and `security:release`;
- the `docs:*` documentation commands;
- the `quality_profile` and `auto_provision` settings and the `--untrusted`
  startup mode.

A build from `main` reports version 1.3.1 as well, so the version number does
not tell whether a command is available: `kcode --help` lists the commands of
the build in use. The [changelog](CHANGELOG.md#unreleased) lists every
unreleased change.

## Overview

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

The PHAR is a launcher, not a bundle of PHPUnit or other QA binaries: Composer
installs the tools into `.kcode/vendor`, next to the configuration `kcode`
generates for them. Devkit owns the reusable mechanisms; each project owns its
tests, thresholds, baselines and release criteria.

### Engineering assurance vision

Devkit brings independent engineering controls into one local-first,
evidence-driven toolchain. The diagram is the target architecture, not a claim
that every pillar is implemented: the table below it lists what each pillar
holds. A dashed pillar belongs to the vision only. Devkit has no capability for
it, and the [roadmap](docs/security/SECURITY-ROADMAP.md) holds no item for it.

```mermaid
flowchart TB
    subgraph Pillars["Engineering Assurance · Target architecture"]
        direction TB
        Q["Quality<br/>Engineering"]
        S["Security<br/>Engineering"]
        C["Supply Chain<br/>Assurance"]
        A["Architecture<br/>Assurance"]
        K["Knowledge<br/>Engineering"]
        P["Performance<br/>Engineering"]
        G["Compliance<br/>Engineering"]
    end
    Q --- D["KaririCode Devkit<br/>Evidence-Driven Software Engineering"]
    S --- D
    C --- D
    A --- D
    K --- D
    P -.- D
    G -.- D
    D --> E["Unified policy, evidence and traceability"]
    E --> R["Local · Docker (optional) · CI/CD"]
    classDef core fill:#274b40,stroke:#379577,color:#fff,stroke-width:2px
    classDef vision stroke-dasharray: 5 5
    class D core
    class P,G vision
```

| Pillar | Released | Unreleased |
|---|---|---|
| Quality | `quality`, `cs:fix`, `analyse`, `test`, `rector`, `complexity`; mutation testing with `run infection` and `evidence` | None |
| Security | `security`, `secret:scan` | `security:sca`, `security:scan`, `security:image`, `security:dast` |
| Supply chain | `sbom`, the release checksum | `security:dependencies`, `security:release` |
| Architecture | None | `docs:architecture` |
| Knowledge | None | The other `docs:*` commands |
| Performance | None | None |
| Compliance | None | None |

`kcode assure` (unreleased) is the unified decision of the diagram: it runs
the controls a profile selects, each of them one of the commands above, and can
export a versioned summary with their reports.

[Security architecture](docs/security/SECURITY-ARCHITECTURE.md) ·
[Threat model](docs/security/THREAT-MODEL.md) ·
[Roadmap](docs/security/SECURITY-ROADMAP.md) ·
[Research and standards](docs/research/SECURITY-LITERATURE-REVIEW.md)

## Requirements

- PHP 8.4 or later
- Composer 2
- Network access when `kcode init` installs the toolchain
- Docker with Compose v2, only for the container mode
- Python 3.10 or later on the host, only for `kcode evidence`

The unreleased security commands also need a trusted Linux host and the pinned
executables their guides name; Devkit does not install them.

## Installation

Download the release PHAR and its checksum, and install the PHAR only when the
checksum matches (Linux and WSL2):

```bash
curl -fsSLo kcode.phar https://github.com/KaririCode-PHP/devkit/releases/download/v1.3.1/kcode.phar
curl -fsSLo kcode.phar.sha256 https://github.com/KaririCode-PHP/devkit/releases/download/v1.3.1/kcode.phar.sha256
sha256sum -c kcode.phar.sha256 && sudo install -m 0755 kcode.phar /usr/local/bin/kcode
kcode --version
```

Or install it with Composer, and add Composer's global bin directory to `PATH`:

```bash
composer global require kariricode/devkit:1.3.1
```

[Releases](docs/RELEASES.md) describes the verification in detail and how to
upgrade.

## Usage

```bash
cd /path/to/your-php-project
composer install
kcode init --config   # generate .kcode/, install the tools, scaffold devkit.php
# Review devkit.php before pinning the versions.
kcode init --lock     # write devkit.lock
kcode quality         # style check, PHPStan, Psalm and PHPUnit
```

A new project needs its source and test directories and their PSR-4 mappings in
`composer.json` before `kcode init`. A project that already carries QA tools in
`require-dev`, root tool configs or Docker scaffolding can preview their
removal with `kcode migrate --dry-run`; `--keep-configs` leaves the root
configs in place. [Adoption](docs/ADOPTION.md) covers both cases.

The same commands run in the generated PHP container:

```bash
kcode up
kcode --docker quality
kcode exec php -v
kcode down
```

Commit `devkit.php` and `devkit.lock`. `.kcode/` is generated: `kcode init`
adds it to `.gitignore` and recreates it at any time. The tools read the
generated configuration unless `root_configs` is `true` in `devkit.php`, which
gives a tool config committed at the project root precedence. See
[Configuration](docs/CONFIGURATION.md).

## Commands

| Goal | Command |
|---|---|
| Provision the toolchain | `kcode init` |
| Style check, static analysis and tests | `kcode quality` |
| Tests, with coverage | `kcode test`, `kcode test --coverage` |
| PHPStan and Psalm | `kcode analyse` |
| Check or fix style | `kcode cs:fix --check`, `kcode cs:fix` |
| Preview or apply refactoring | `kcode rector`, `kcode rector --fix` |
| Style fixes and refactoring together | `kcode format` |
| One tool of the toolchain | `kcode run phpstan analyse` |
| Dependency audit | `kcode security` |
| Secret scan | `kcode secret:scan` |
| Complexity budgets | `kcode complexity` |
| CycloneDX SBOM | `kcode sbom` |
| Selected controls as one decision (unreleased) | `kcode assure --plan`, `kcode assure` |
| Pinned lock audit with evidence (unreleased) | `kcode security:sca --help` |
| Unified security scan (unreleased) | `kcode security:scan --help` |
| Container image scan, opt-in (unreleased) | `kcode security:image --help` |
| Authorized application scan, opt-in (unreleased) | `kcode security:dast --help` |
| Dependency review by scope (unreleased) | `kcode security:dependencies --help` |
| Release admission (unreleased) | `kcode security:release --help` |
| Preview a migration | `kcode migrate --dry-run` |
| Remove generated reports | `kcode clean` |

`kcode quality` runs the style check, PHPStan, Psalm and PHPUnit, and nothing
else. Mutation testing, complexity budgets, secret scanning and the SBOM are
separate commands, to run as gates of their own; `kcode assure` (unreleased)
can select the first three as controls. `kcode --help` lists every command,
and the [CLI reference](docs/CLI.md) describes them.

## Independent consumers and policies

Devkit is not a KaririCode Framework runtime dependency and does not require
its packages, repository layout, documentation site or namespace. Symfony and
Laravel applications, independent Composer libraries and private PHP
applications adopt it with their own configuration. Framework-specific
extensions and tool compatibility remain the consuming project's to validate.

```mermaid
flowchart TD
    subgraph Consumers["Independent PHP projects"]
        A["Symfony application"]
        B["Laravel application"]
        C["Independent Composer library"]
        D["KaririCode component"]
    end
    A --> E["kcode CLI"]
    B --> E
    C --> E
    D --> E
    E --> F["Project detection"]
    F --> P{"Adopted project?"}
    P -->|"No"| H["Explicit kcode init"]
    H --> G["Project-owned configuration"]
    P -->|"Yes"| G
    G --> I["Generic or KaririCode quality profile"]
    I --> J["Generated .kcode + pinned toolchain"]
    J --> K["Host execution"]
    J --> L["Optional Docker execution"]
    K --> M["Reports and exit codes"]
    L --> M
    M --> N["Consumer-owned quality and release gates"]
```

A project adopts Devkit by running `kcode init` or by committing `devkit.php`.
In an adopted project, a command installs the toolchain when it is missing;
`KCODE_NO_PROVISION=1` turns that off.

The quality profile and the provisioning setting are unreleased:

- `quality_profile` selects the rule set. `generic` applies PSR-12 and Rector's
  code-quality set to every detected source directory, and forces no PHP 8.4
  migration. `kariricode` adds the PHP 8.4 migration rules, a wider Rector set
  and the `src/Contract` exclusion. A `kariricode/*` package defaults to
  `kariricode`, and every other project to `generic`.
- `auto_provision` decides the automatic installation explicitly. Without it, a
  committed `devkit.lock` also marks a project as adopted.

Release 1.3.1 applies the `kariricode` rules to every project.

```php
<?php

return [
    'quality_profile' => 'generic',
    'auto_provision' => true,
    'root_configs' => true,
    'exclude_dirs' => [],
];
```

A profile is a starting point, not a certification or a framework integration.
Review the test suites, the PHP requirement, the root configs and the tool
versions before replacing gates that already work. See
[Configuration](docs/CONFIGURATION.md) and
[ADR-010](docs/adr/ADR-010-consumer-independence.md).

## Knowledge and documentation pipeline

The `docs:*` commands (unreleased) export verified, versioned knowledge
artifacts for any valid Composer package. The project owner selects the
sources, the disclosures, the release tags and the publication criteria; a
downstream consumer owns acquisition, rendering, branding, hosting and
deployment.

```mermaid
flowchart LR
    S["Project source and Markdown"] --> I["Inventory and provenance"]
    I --> E["Declarations and architecture"]
    E --> T["Traceability and evidence identities"]
    T --> X["docs:export"]
    X --> V["docs:export:verify"]
    V --> F["docs:federate"]
    V --> P["docs:portal / content"]
    F --> P
    P --> A["Admitted page bundles"]
    A --> K["KaririCode Engineering Portal"]
    A --> U["Independent portals and CI consumers"]
    K --> Q["Consumer publication policy"]
    U --> R["Consumer publication policy"]
```

The KaririCode Engineering Portal is one downstream consumer, not an input to
Devkit: the discovery of KaririCode repositories, the public inventory and the
brand assets belong to the portal's own repository. A documentation export
does not execute examples, certify runtime behavior or authorize public
disclosure. See
[Documentation sources and verification](docs/DOCUMENTATION.md).

## Shared quality and evidence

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

`complexity`, `secret:scan`, `sbom` and `coverage:evidence` are checks every
project can run as gates of its own, and `evidence` analyzes the mutation and
coverage reports a project produced. The mutation orchestration is
experimental: it compares independent partitions with the full-run reference,
and a passing diagnostic is not full acceptance.

- [Shared quality and evidence](docs/EVIDENCE.md)
- [Mutation testing](docs/MUTATION.md)
- [Consumer migration](docs/quality/shared-quality-migration.md)

## Development

```bash
composer install
php bin/kcode init
php bin/kcode quality
php -d phar.readonly=0 bin/build-phar.php
php build/kcode.phar --help
php build/kcode.phar --no-docker evidence self-test
```

`composer.json` and the `Makefile` wrap the same steps (`composer
kcode:quality`, `composer build`, `make help`). [Building](docs/BUILDING.md)
describes the PHAR build, and [CI](docs/CI.md) the gates a pull request passes.

## Documentation

| Guide | Purpose |
|---|---|
| [Handbook](docs/README.md) | Where to start, by reader |
| [Adoption](docs/ADOPTION.md) | New and existing projects |
| [CLI](docs/CLI.md) | Commands and options |
| [Configuration](docs/CONFIGURATION.md) | `devkit.php` settings and version locking |
| [Docker](docs/DOCKER.md) | Container runtime |
| [CI](docs/CI.md) | Reproducible gates |
| [Troubleshooting](docs/TROUBLESHOOTING.md) | Diagnosing failures |
| [Evidence](docs/EVIDENCE.md), [Mutation](docs/MUTATION.md) | Shared checks, evidence tools and mutation testing |
| [Documentation commands](docs/DOCUMENTATION.md) | Documentation sources, verification and export |
| [Security scan](docs/security/SECURITY-SCAN.md), [Supply chain](docs/security/SUPPLY-CHAIN.md) | The security commands and the release admission |
| [Architecture](docs/ARCHITECTURE.md) | Components and lifecycle |
| [Building](docs/BUILDING.md), [Releases](docs/RELEASES.md) | Building and verifying the artifact |
| [Technical index](docs/INDEX.md) | Specifications, ADRs and the security engineering documents |
| [README standard](docs/README-STANDARD.md) | The README layout and GitHub About of every KaririCode repository |

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes, and
keep sensitive details out of public issues.

`kcode` loads the project's Composer autoloader and `devkit.php`, and its tools
execute the project's code: run it only on a project and a host you trust. The
unreleased security commands keep that boundary. They run on a trusted Linux
host, with pinned executables that Devkit does not install, and they are not a
sandbox or an independent trust service. A passing scan is not proof of
security.

- [Threat model](docs/security/THREAT-MODEL.md) and
  [security architecture](docs/security/SECURITY-ARCHITECTURE.md)
- [Composer security provider](docs/security/COMPOSER-PROVIDER.md),
  [unified security scan](docs/security/SECURITY-SCAN.md) and
  [opt-in image and application scans](docs/security/ADVANCED-CHECKS.md)
- [Supply chain](docs/security/SUPPLY-CHAIN.md) and
  [policy and evidence](docs/security/SECURITY-POLICY.md)
- [Regression and acceptance record](docs/security/SECURITY-REGRESSION.md)

## Contributing

Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/devkit/issues). Pull requests
use English Conventional Commits and must pass the CI gates.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE) © Walmir Silva / KaririCode Framework
