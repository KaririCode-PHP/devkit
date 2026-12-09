# KaririCode Devkit

[![CI](https://github.com/KaririCode-PHP/devkit/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/devkit/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/devkit)](https://packagist.org/packages/kariricode/devkit)
[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)

Framework-independent PHP engineering toolchain. Provision PHPUnit, PHPStan, Psalm, PHP-CS-Fixer and Rector into each project's `.kcode/` and run them through one CLI, with source-driven documentation, architecture and evidence capabilities.

The tools run on the host or in a generated PHP container, so components don't
repeat QA dependencies, tool configuration or Docker scaffolding.

> Version boundary: shared quality commands, evidence and experimental mutation orchestration are introduced in **1.3.0**. Verify that the [v1.3.0 release](https://github.com/KaririCode-PHP/devkit/releases/tag/v1.3.0) and its checksum asset are published before installation. A source build's version is not proof of release availability.

## Engineering assurance vision

DevKit brings independent PHP engineering controls into a local-first,
evidence-driven toolchain. The following diagram is the **target architecture**,
not a claim that every engine is already implemented. Solid lines show the
proposed integration model; individual capabilities have explicit maturity and
acceptance criteria in the [roadmap](docs/security/SECURITY-ROADMAP.md).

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
    Q --- D["KaririCode DevKit<br/>Evidence-Driven Software Engineering"]
    S --- D
    C --- D
    A --- D
    K --- D
    P --- D
    G --- D
    D --> E["Unified policy, evidence and traceability"]
    E --> R["Local · Docker (optional) · CI/CD"]
    classDef core fill:#274b40,stroke:#379577,color:#fff,stroke-width:2px
    class D core
```

Current security capabilities are Composer dependency auditing, heuristic
secret scanning, a Composer-derived CycloneDX SBOM and release checksum
verification. The Security Foundation initiative is unreleased. Its detection
phase is implemented: `kcode security:scan` runs pinned Composer, Psalm,
Gitleaks and Semgrep executables under an owner policy and reports a summary,
evidence JSON and SARIF. Its supply-chain phase is implemented as well: the
SBOM states scopes and the dependency graph,
`kcode security:dependencies` reviews declared licenses and audit findings by
scope, and `kcode security:release` decides the release admission of a built
artifact from its checksum, its GitHub artifact attestation, the scan evidence
and the SBOM. The advanced phase is implemented too: the scan can also read
`composer.json`, GitHub Actions workflows, Dockerfiles and PHP ini files with
Semgrep, the opt-in `kcode security:image` scans one explicitly selected
container image with a pinned Trivy executable, without a container engine,
and the opt-in `kcode security:dast` attacks one explicitly authorized
application on the loopback interface with a pinned ZAP release. The research
phase measured an experimental check built on KaririCode Parser against the
Psalm and Semgrep results and ended with a no-go decision: the check is not
part of the product. The last phase is implemented too: `kcode assure` runs
the checks a profile selects, each of them an existing command, as one
decision, and can export a versioned summary with the reports of its controls.

[Research and standards](docs/research/SECURITY-LITERATURE-REVIEW.md) ·
[Security architecture](docs/security/SECURITY-ARCHITECTURE.md) ·
[Master roadmap](docs/security/SECURITY-ROADMAP.md) ·
[Threat model](docs/security/THREAT-MODEL.md)

## Contents

- [Engineering assurance vision](#engineering-assurance-vision)
- [Overview](#overview)
- [Independent consumers and policies](#independent-consumers-and-policies)
- [Knowledge and documentation pipeline](#knowledge-and-documentation-pipeline)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Commands](#commands)
- [Shared quality and evidence (1.3.0+)](#shared-quality-and-evidence-130)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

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

The PHAR is a lightweight launcher, not a bundle of PHPUnit or other QA binaries. Composer installs tools into .kcode/vendor. Devkit owns reusable mechanisms; consumers own tests, thresholds, baselines and release criteria.

## Independent consumers and policies

DevKit is a standalone product. It is not a KaririCode Framework runtime
dependency and does not require its packages, repository organization,
documentation site, or namespace. Symfony and Laravel applications, independent
Composer libraries and private PHP applications can adopt it using their own
configuration. Framework-specific extensions and tool compatibility must be
validated by the consuming project.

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

**Source candidate behavior (Unreleased):** any project can adopt DevKit
by committing `devkit.php`, committing `devkit.lock`, or running
`kcode init`. An explicit `auto_provision` setting controls automatic
installation; `KCODE_NO_PROVISION=1` still takes precedence.

The generic profile uses PSR-12, includes all detected source directories
without implicit contract exclusions, and does not force a PHP 8.4 migration.
The optional KaririCode profile retains the existing stricter rules and
exclusions. Existing `kariricode/*` projects retain their historical profile
and provisioning behavior as a compatibility bridge; explicit settings take
precedence for every vendor. New projects should select their profile explicitly.

```php
<?php
return [
    'quality_profile' => 'generic',
    'auto_provision' => true,
    'root_configs' => true,
    'exclude_dirs' => [],
];
```

The profile is a starting point, not a certification or framework integration.
Review the actual test suites, PHP requirements, root configs and tool versions
before replacing working gates. See [Configuration](docs/CONFIGURATION.md) and
[ADR-010](docs/adr/ADR-010-consumer-independence.md).

## Knowledge and documentation pipeline

DevKit exports verified, versioned knowledge artifacts for any valid Composer
package. The documentation commands are currently Unreleased. The project
owner selects sources, disclosures, release tags and publication criteria;
external consumers own acquisition, rendering, branding, hosting and deployment.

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
DevKit. Discovery of KaririCode repositories, public inventory and brand assets
belong to the separate portal repository. A documentation export does not
execute examples, certify runtime behavior or authorize public disclosure.

## Requirements

PHP 8.4+, Composer 2.x and network access for initial installation. Docker with Compose v2 is optional. Python 3.10+ is needed only for host evidence commands.

## Installation

Linux / WSL2, verify the published 1.3.1 release and checksum first:

```bash
set -e
curl -fsSLo kcode.phar https://github.com/KaririCode-PHP/devkit/releases/download/v1.3.1/kcode.phar
curl -fsSLo kcode.phar.sha256 https://github.com/KaririCode-PHP/devkit/releases/download/v1.3.1/kcode.phar.sha256
sha256sum -c kcode.phar.sha256
sudo install -m 0755 kcode.phar /usr/local/bin/kcode
kcode --version
```

Alternatively: `composer global require kariricode/devkit:1.3.1` (add the global bin directory to PATH). See [Releases](docs/RELEASES.md) for upgrading safely.

## Usage

```bash
cd /path/to/your-php-project
composer install
kcode init --config
# Review devkit.php and keep existing intentional root configs.
kcode init --lock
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
| Selected controls as one decision (unreleased) | kcode assure --plan / kcode assure |
| Tests / coverage | kcode test / kcode test --coverage |
| PHPStan and Psalm | kcode analyse |
| One tool | kcode run phpstan analyse |
| Check / fix style | kcode cs:fix --check / kcode cs:fix |
| Preview / apply refactoring | kcode rector / kcode rector --fix |
| Dependency audit | kcode security |
| Pinned lock audit with evidence (unreleased) | kcode security:sca --help |
| Unified security scan (unreleased) | kcode security:scan --help |
| Container image scan, opt-in (unreleased) | kcode security:image --help |
| Authorized application scan, opt-in (unreleased) | kcode security:dast --help |
| Release admission (unreleased) | kcode security:release --help |
| Extra installed tool | kcode run infection --help |
| Preview migration | kcode migrate --dry-run |
| Clean generated reports | kcode clean |

The standard quality pipeline runs style, PHPStan, Psalm and PHPUnit. It does **not** implicitly run mutation testing, complexity, secret scanning, SBOM or certification. Compose those gates explicitly, or select them as controls of the unreleased [`kcode assure`](docs/CLI.md#unified-assurance-run-unreleased). [Full CLI reference](docs/CLI.md).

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

## Development

```bash
composer install
php bin/kcode init
php bin/kcode quality
php -d phar.readonly=0 bin/build-phar.php
php build/kcode.phar --help
# Development builds with evidence support:
php build/kcode.phar --no-docker evidence self-test
```

Use English Conventional Commits and validate the exact candidate before submitting a PR.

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
| [Security roadmap](docs/security/SECURITY-ROADMAP.md) | Security engineering and assurance milestones |
| [Security research](docs/research/SECURITY-LITERATURE-REVIEW.md) | Literature, standards and provider evaluation |
| [Technical index](docs/INDEX.md) | Specifications and ADRs |
| [README standard](docs/README-STANDARD.md) | The README layout and the GitHub About of every KaririCode repository |

## Security

Follow the [security policy](SECURITY.md) for private vulnerability reporting
and coordinated disclosure. Do not open a public issue containing sensitive details.
See the [security regression and acceptance gates](docs/security/SECURITY-REGRESSION.md)
and [P0 essential foundation](docs/security/P0-CLOSURE.md).
The new security foundation runs on a trusted host. Its scanner integrations are
the [Composer security provider](docs/security/COMPOSER-PROVIDER.md) and the
[unified security scan](docs/security/SECURITY-SCAN.md) with Psalm taint analysis,
Gitleaks and Semgrep, and the opt-in
[container image scan](docs/security/ADVANCED-CHECKS.md) with Trivy and
[authorized application scan](docs/security/ADVANCED-CHECKS.md#authorized-application-scan-kcode-securitydast)
with ZAP. It is not a sandbox or an independent trust service, and a passing
scan is not proof of security.

## Contributing

Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/devkit/issues); pull requests
must pass the CI gates.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE) © Walmir Silva / KaririCode Framework
