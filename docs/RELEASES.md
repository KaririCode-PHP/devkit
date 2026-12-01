# Releases and supply chain

[Handbook](README.md) · [Building](BUILDING.md) · [Changelog](../CHANGELOG.md)

Version 1.3.0 introduces shared quality, evidence and experimental measured mutation profiles. Verify the actual GitHub release before migrating; v1.2.2 is the preceding release. Existing version tags are immutable.

## Consumer verification

Choose an explicit tag at [GitHub Releases](https://github.com/KaririCode-PHP/devkit/releases), obtain a trusted asset SHA-256, verify before installing, check version and help, initialize with compatible committed locks, and compare gates before deleting old scripts.

v1.2.2 kcode.phar SHA-256: `11b889f49c9d11445dabac3ac8c725819cd5e33d30eee609db49691746423487`. Do not reuse it for another build.

```mermaid
flowchart TD
    A["Reviewed source and changelog"] --> B["Align version and target tag"]
    B --> C["CI and PHAR smoke"]
    C --> D{"Approved?"}
    D -->|No| A
    D -->|Yes| E["Tag reviewed commit"]
    E --> F["Release workflow builds asset"]
    F --> G["Verify version, digest and consumer smoke"]
    G --> H["Pin release in consumers"]
```

The [release workflow](../.github/workflows/release.yml) accepts a v* tag push or completion of CI/Code Quality on main. It publishes a new version only when both workflows have succeeded for the exact current main SHA, the source version matches the target tag and a nonempty versioned changelog section exists. It builds and smoke-tests a read-only candidate, then publishes its PHAR and checksum from a separate write-permission job. Existing tags must identify the same commit and are never moved. A version that already has a release is not republished. Manual tagging remains possible after approval (replace placeholders):

```bash
git tag -a vX.Y.Z -m "KaririCode DevKit vX.Y.Z" REVIEWED_COMMIT
git push origin refs/tags/vX.Y.Z
```

Verify the actual downloaded artifact before updating consumers. Do not move existing tags; publish a corrective version. See [shared-tool migration](quality/shared-quality-migration.md).
