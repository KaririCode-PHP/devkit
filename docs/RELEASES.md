# Releases and supply chain

[Handbook](README.md) · [Building](BUILDING.md) · [Changelog](../CHANGELOG.md)

Latest verified published release for this handbook: v1.2.2. Shared quality, evidence and measured mutation profiles are development features. A new tag is required before consumers migrate.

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

The current [release workflow](../.github/workflows/release.yml) triggers on v* tag pushes, builds and smoke-tests the PHAR, extracts the matching changelog section and attaches the asset. It does not currently enforce version/tag equality or emit a separate checksum file; maintainers must verify both explicitly. Ensure development evidence self-tests pass. Example after approved version update (replace placeholders):

```bash
git tag -a vX.Y.Z -m "KaririCode DevKit vX.Y.Z" REVIEWED_COMMIT
git push origin refs/tags/vX.Y.Z
```

Verify the actual downloaded artifact before updating consumers. Do not move existing tags; publish a corrective version. See [shared-tool migration](quality/shared-quality-migration.md).
