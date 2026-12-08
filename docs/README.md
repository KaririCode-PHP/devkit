# Documentation handbook

[Project README](../README.md) · [Technical index](INDEX.md) · [Changelog](../CHANGELOG.md)

| Reader | Start here |
|---|---|
| First-time user | [Adoption](ADOPTION.md), [CLI](CLI.md), [Configuration](CONFIGURATION.md) |
| Developer | [Docker](DOCKER.md), [Troubleshooting](TROUBLESHOOTING.md) |
| CI maintainer | [CI](CI.md), [Evidence](EVIDENCE.md), [Mutation](MUTATION.md) |
| Documentation maintainer | [Documentation sources and verification](DOCUMENTATION.md), [README standard](README-STANDARD.md) |
| Contributor | [Architecture](ARCHITECTURE.md), [Specifications and ADRs](INDEX.md), [Building](BUILDING.md) |
| Security engineer | [Security roadmap](security/SECURITY-ROADMAP.md), [Threat model](security/THREAT-MODEL.md), [Research](research/SECURITY-LITERATURE-REVIEW.md) |
| Release maintainer | [Releases](RELEASES.md), [Consumer migration](quality/shared-quality-migration.md) |

v1.2.2 supports the core CLI, provisioning, Docker and migration. Version 1.3.0 introduces shared PHP checks, evidence and experimental mutation runtime profiling. Verify publication of the corresponding release before using those commands; do not infer availability from a source build's version.

DevKit owns reusable mechanisms; projects own their quality policy. Execute only trusted project configuration, Composer dependencies and executable PHP coverage. Generated files are disposable; evidence may contain proprietary code and should have controlled access.
