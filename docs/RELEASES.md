# Releases and supply chain

[Handbook](README.md) · [Building](BUILDING.md) · [Changelog](../CHANGELOG.md)

The latest release is 1.7.0 (2026-12-11). It adds `kcode perf:audit`, which reports the loops whose cost grows with the square of their array under rules that a measurement proves, and `kcode perf:cachegrind`, which compares the instruction counts of the project's benchmarks with a committed baseline; the devkit itself meets the gate of the specification it checks. `kcode spec:check` and `kcode docs:examples:run` exist since 1.6.0. The JSON output of the commands, the Agent Skill and the MCP server exist since 1.5.0; the unified assurance run, the security commands and the documentation commands exist since 1.4.0; shared quality checks, evidence analysis and the experimental measured mutation profiles since 1.3.0. The changelog lists what each release holds. Existing version tags are immutable.

## Consumer verification

Choose an explicit tag at [GitHub Releases](https://github.com/KaririCode-PHP/devkit/releases), obtain a trusted asset SHA-256, verify before installing, check version and help, initialize with compatible committed locks, and compare gates before deleting old scripts. The [README](../README.md#installation) holds the installation commands for the latest release.

Releases from 1.3.0 on carry the PHAR and its checksum file `kcode.phar.sha256`. The workflow that published the earlier releases attached the PHAR only; the SHA-256 of the v1.2.2 `kcode.phar` is `11b889f49c9d11445dabac3ac8c725819cd5e33d30eee609db49691746423487`. Do not reuse a digest for another build.

Releases up to v1.3.1 carry no attestation. From 1.4.0 on, the release workflow also attests the PHAR and publishes the bundle `kcode.phar.sigstore.json`, the GitHub artifact attestation (SLSA build provenance) of the PHAR. Verify it with a GitHub CLI that has the `attestation` command; the trust roots are the ones Sigstore and GitHub publish:

```bash
sha256sum -c kcode.phar.sha256
gh attestation verify kcode.phar --repo KaririCode-PHP/devkit \
  --signer-workflow KaririCode-PHP/devkit/.github/workflows/release.yml \
  --source-digest <commit of the release tag> --deny-self-hosted-runners
```

Add `--bundle kcode.phar.sigstore.json` to verify the downloaded bundle without a GitHub account. The attestation says which workflow run built these bytes from which commit; no SLSA level is claimed. See [supply chain](security/SUPPLY-CHAIN.md#release-artifacts).

```mermaid
flowchart TD
    A["Reviewed source and changelog"] --> B["Align version and target tag"]
    B --> C["CI and PHAR smoke"]
    C --> D{"Approved?"}
    D -->|No| A
    D -->|Yes| E["Merge to main (a manual tag is optional)"]
    E --> F["Release workflow builds asset"]
    F --> G["Verify version, digest and consumer smoke"]
    G --> H["Pin release in consumers"]
```

The [release workflow](../.github/workflows/release.yml) accepts a `v*` tag push or completion of CI/Code Quality on main. It publishes a new version only when both workflows have succeeded for the exact current main SHA, the source version matches the target tag and a nonempty versioned changelog section exists. It builds and smoke-tests a candidate in a job with a read-only token, attests that PHAR in a job that runs no project code, and then publishes the PHAR, its checksum and the attestation bundle from a separate write-permission job. Before it publishes, that job compares the PHAR and the release notes with the digests the candidate job produced, verifies the attestation with `gh attestation verify` and rechecks both workflows and the head of main. The attestation steps run only when a release is published. Existing tags must identify the same commit and are never moved. A version that already has a release is not republished. Manual tagging remains possible after approval; the tag must be `v` followed by the source version and point to the current main commit (replace placeholders):

```bash
git tag -a vX.Y.Z -m "KaririCode Devkit vX.Y.Z" REVIEWED_COMMIT
git push origin refs/tags/vX.Y.Z
```

Verify the actual downloaded artifact before updating consumers. Do not move existing tags; publish a corrective version. See [shared-tool migration](quality/shared-quality-migration.md).
