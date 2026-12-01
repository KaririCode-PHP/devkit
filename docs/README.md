# Documentation handbook

[Project README](../README.md) · [Technical index](INDEX.md) · [Changelog](../CHANGELOG.md)

| Reader | Start here |
|---|---|
| First-time user | [Adoption](ADOPTION.md), [CLI](CLI.md), [Configuration](CONFIGURATION.md) |
| Developer | [Docker](DOCKER.md), [Troubleshooting](TROUBLESHOOTING.md) |
| CI maintainer | [CI](CI.md), [Evidence](EVIDENCE.md), [Mutation](MUTATION.md) |
| Contributor | [Architecture](ARCHITECTURE.md), [Specifications and ADRs](INDEX.md), [Building](BUILDING.md) |
| Release maintainer | [Releases](RELEASES.md), [Consumer migration](quality/shared-quality-migration.md) |

Published v1.2.2 supports the core CLI, provisioning, Docker and migration. Shared PHP checks, evidence and mutation runtime profiling are development features not yet published in a new tag. Do not infer availability from the version printed by a source build.

DevKit owns reusable mechanisms; projects own their quality policy. Execute only trusted project configuration, Composer dependencies and executable PHP coverage. Generated files are disposable; evidence may contain proprietary code and should have controlled access.
