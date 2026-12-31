# Documentation handbook

[Project README](../README.md) · [Technical index](INDEX.md) · [Changelog](../CHANGELOG.md)

| Reader | Start here |
|---|---|
| First-time user | [Adoption](ADOPTION.md), [CLI](CLI.md), [Configuration](CONFIGURATION.md) |
| Developer | [Docker](DOCKER.md), [Troubleshooting](TROUBLESHOOTING.md) |
| CI maintainer | [CI](CI.md), [Evidence](EVIDENCE.md), [Mutation](MUTATION.md) |
| AI agent user | [AI agents](AI-AGENTS.md), [CLI JSON output](CLI.md#json-output) |
| Documentation maintainer | [Documentation sources and verification](DOCUMENTATION.md), [README standard](README-STANDARD.md) |
| Security engineer | [Unified security scan](security/SECURITY-SCAN.md), [Composer security provider](security/COMPOSER-PROVIDER.md), [Opt-in advanced checks](security/ADVANCED-CHECKS.md), [Threat model](security/THREAT-MODEL.md) |
| Release maintainer | [Releases](RELEASES.md), [Supply chain](security/SUPPLY-CHAIN.md), [Quality record](quality/QD-V4111-COMPLIANCE.md), [Consumer migration](quality/shared-quality-migration.md) |
| Contributor | [Architecture](ARCHITECTURE.md), [Building](BUILDING.md), [Specifications and ADRs](INDEX.md) |

The [technical index](INDEX.md) lists every document, including the security
engineering records and the research behind them.

The release target is 1.16.1 (publication requires the admitted signed tag). A command or setting marked "(unreleased)" exists
only on the `main` branch; the [changelog](../CHANGELOG.md#unreleased) lists
those changes.

Devkit owns the reusable mechanisms, and each project owns its quality policy.
`kcode` executes the project it runs in: its configuration, its Composer
dependencies, its tests and the PHP coverage files PHPUnit writes. Run it only
on a project you trust. Generated files are disposable. Evidence may contain
proprietary code and should have controlled access.
