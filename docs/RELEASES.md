# Releases and supply chain

[Handbook](README.md) · [Building](BUILDING.md) · [Changelog](../CHANGELOG.md)

Release 2.1.0 changes the PHP rules of `kcode security:scan` and nothing else that ships ([ADR-052](adr/ADR-052-scanner-rules-read-the-backslash-and-the-digest.md)). `semgrep` reads a native function or constant with a leading backslash, such as `\md5($password)`, as `opengrep` did before. Both report the digest of a Pwned Passwords range query when it comes from a salted password, or when the method also stores it, returns it or compares it with a stored one. A scan that passed with 2.0.0 can therefore end with 1. No command, option, setting, exit code, report format or policy threshold changes. Publication requires successful candidate CI and a signed tag on the admitted main revision.

Release 2.0.0 can break a script or a project, in three ways ([ADR-048](adr/ADR-048-cli-check-status.md)):

- `kcode security:sca` prints the decision. Add `--json` where a script reads the evidence document; its format has not changed.
- The Composer package needs `kariricode/contract` ^3.0. A project that stays on Contract 2 stays on 1.16.0.
- Invalid arguments of a documentation command, and an error that a command does not handle, end with 2 instead of 1.

It bundles Specification 4.12.0, adds `--json` to `security` and `secret:scan`, and counts the branches of `src/` in CI. It also has what 1.16.1 prepared, which was not published. A pipeline can see three more differences. First, a command stops at a file that it cannot read or write, where 1.16.0 passed, went on or called the file missing. It ends with 2. Second, a check that could not run ends with 2, where it ended with 1, with 255 or with the status of Composer or Docker: `secret:scan`, `sbom`, `coverage:evidence`, `perf:audit`, `perf:cachegrind`, `perf:profile` and `docs:examples:run`. Third, `sbom` refuses, with 2, a manifest or a lock whose packages or requirements are neither an object nor a list, where it passed. The [changelog](../CHANGELOG.md) lists each case. The results inside `kcode` are typed objects instead of arrays, each PHP type is marked `@internal` ([ADR-045](adr/ADR-045-php-types-are-internal.md)), both locks are committed ([ADR-046](adr/ADR-046-committed-locks.md)), `composer security` runs the security gate of this repository, and the full mutation campaign of CI takes minutes instead of an hour. The [quality record](quality/QD-V4120-COMPLIANCE.md) names the gates that stay open. Publication requires successful candidate CI and a signed tag on the admitted main revision.

Release 1.16.0 bundles the signed Specification 4.11.1 reference (E-102), adds the full-source mutation campaign and its Composer alias, expands the conformance suite, and introduces diagnostic native mutation coverage reuse. It also adds machine-readable complexity, configuration-provider and assurance reports. The mandatory mutation campaign and existing admission workflow remain unchanged. The remaining known conformance work is tracked in [issue #123](https://github.com/KaririCode-PHP/devkit/issues/123); the release does not claim complete closure of that issue. Publication requires successful candidate CI and a signed tag on the admitted main revision.

Release 1.15.0 bundles the signed Specification 4.11.0 reference (E-101) and refuses a wrong setting that earlier releases ignored: a `tools` of `devkit.php` that is not an array or has an entry whose name or constraint is not a string, and a value of `KCODE_DOCKER` or `KCODE_NO_PROVISION` outside the documented ones. The message names the setting; correct it or remove it before upgrading a pipeline ([Configuration](CONFIGURATION.md#settings)). `kcode security:scan` leaves out the `sha1()` of a Pwned Passwords range query ([ADR-043](adr/ADR-043-pwned-passwords-range-query.md)); no other scanner rule and no policy threshold changes. The README shows what the tool does before how to install it, and [ADR-042](adr/ADR-042-compatibility-promise.md) says what a version number promises. Publication requires successful candidate CI and the signed tag described below.

Release 1.14.2 (2026-12-27) classifies three verified public Valkey provenance findings in the exact audited Redis candidate as informational ([ADR-041](adr/ADR-041-public-valkey-catalog-provenance.md)), retaining every finding and refusing any changed source, occurrence, rule, project identity or bundled provenance record. Scanner configuration and owner policy thresholds are unchanged. Release 1.14.1 (2026-12-27) bundled the signed Specification 4.10.3 reference and transports the four exact Parser cognitive exceptions (E-100).

Release 1.14.0 (2026-12-26) bundled the signed Specification 4.10.1 reference (E-099) and introduced the opt-in first-party PHPStan cognitive extension ([ADR-040](adr/ADR-040-first-party-cognitive-complexity.md)). The method ceiling remains 15; the independent legacy class constraint is preserved conservatively. Migration is explicit, retains existing analysis paths and budgets, and rejects nonempty dependency-tree selectors.

Release 1.13.0 (2026-12-26) added explicit opt-in OpenGrep 2.2.0 providers for both existing rule scopes, keeps Semgrep as the default, and verifies the official component security floor during artifact admission. It bundles the signed Specification 4.10.0 reference manifest, adds owner-bound ASVS component minimum checks and owner-governed Composer audit transport, and rejects explicitly null assurance profiles. It distinguishes development quality from release admission without changing declarations of verified conformance.

Release 1.12.1 (2026-12-22) corrects five answers of `kcode mcp` to clients of the MCP revision 2026-07-28; clients that start with `initialize` get the same answers as before. It does not claim full conformance with MCP, and [AI agents](AI-AGENTS.md#mcp-server) names the limit that is known. Release 1.12.0 (2026-12-22) added `kcode config:providers`, which checks the configuration a component declares and which `kcode quality` runs when a class implements `ConfigProvider` ([ADR-035](adr/ADR-035-declared-configuration-in-quality.md)), and the experimental `kcode evidence architecture-policy-check`. It is the first release whose PHAR is the one main CI admitted, not a second build ([ADR-034](adr/ADR-034-promote-the-admitted-phar.md)). Release 1.11.0 (2026-12-21) adopts the official KaririCode exception interfaces for audited failures while preserving existing catch behavior. Release 1.10.0 (2026-12-20) added `kcode --no-docker perf:profile`, which collects native PHP stack samples with Excimer from an explicitly selected local workload ([ADR-031](adr/ADR-031-native-stack-sampling.md)). Its Gitleaks provider of `kcode security:scan` no longer reports the SHA-256 recipe digests of `kariricode.lock` under `generic-api-key`, and a credential anywhere else in that file still blocks ([ADR-032](adr/ADR-032-recipe-digests-are-not-generic-api-keys.md)). Like 1.9.1 and 1.9.2, it bundles KaririCode Specification 4.8.1, a patch that changes no rule, so that a project that declares 4.8.1 is checked against it. 1.9.2 (2026-12-18) fixed `kcode perf:cachegrind`, which in some runs counted the first lane measured with OPcache about 8% high: the `opcache` and `jit` modes run with `opcache.file_update_protection=0` ([#77](https://github.com/KaririCode-PHP/devkit/issues/77)). 1.9.0 bundled Specification 4.8.0: `kcode perf:audit` reports the five loops that §13.3 adds, `KC-PERF-004` to `KC-PERF-008`, each proved by a measurement that CI repeats, and `kcode complexity` accepts a baseline entry kept for a hot path (§13.5) only while `devkit.php` declares its lane. It also adds the opt-in pilot `kcode adoption:review`. 1.8.0 bundled Specification 4.6.0, from which `perf:cachegrind` takes its default modes, tolerance and warm-up and the rule proofs their rules, modes and exponents; it was the first release published from its signed tag, and the first whose assets include its CycloneDX SBOM, `kcode.cdx.json`. `kcode perf:audit` and `kcode perf:cachegrind` exist since 1.7.0, and `kcode spec:check` and `kcode docs:examples:run` since 1.6.0. The JSON output of the commands, the Agent Skill and the MCP server exist since 1.5.0; the unified assurance run, the security commands and the documentation commands exist since 1.4.0; shared quality checks, evidence analysis and the experimental measured mutation profiles since 1.3.0. The changelog lists what each release holds. A version tag never moves to another commit. v1.6.0 and v1.7.0 were created as lightweight tags; on 2026-12-11 each was replaced by a tag signed on the same commit, and their releases did not change.

## Consumer verification

Choose an explicit tag at [GitHub Releases](https://github.com/KaririCode-PHP/devkit/releases), obtain a trusted asset SHA-256, verify before installing, check version and help, initialize with compatible committed locks, and compare gates before deleting old scripts. The [README](../README.md#installation) holds the installation commands for the latest release.

Releases from 1.3.0 on carry the PHAR and its checksum file `kcode.phar.sha256`. The workflow that published the earlier releases attached the PHAR only; the SHA-256 of the v1.2.2 `kcode.phar` is `11b889f49c9d11445dabac3ac8c725819cd5e33d30eee609db49691746423487`. Do not reuse a digest for another build.

Releases up to v1.3.1 carry no attestation. Releases from 1.4.0 through 1.11.0 attest the PHAR in the release workflow and publish the bundle `kcode.phar.sigstore.json`, the GitHub artifact attestation (SLSA build provenance) of the PHAR. Verify it with a GitHub CLI that has the `attestation` command; the trust roots are the ones Sigstore and GitHub publish:

```bash
sha256sum -c kcode.phar.sha256
gh attestation verify kcode.phar --repo KaririCode-PHP/devkit \
  --signer-workflow KaririCode-PHP/devkit/.github/workflows/release.yml \
  --source-digest <commit of the release tag> --deny-self-hosted-runners
```

From 1.12.0 on, use `--signer-workflow KaririCode-PHP/devkit/.github/workflows/ci.yml --source-ref refs/heads/main` instead of the release workflow.

Add `--bundle kcode.phar.sigstore.json` to verify the downloaded bundle without a GitHub account. The attestation says which workflow run built these bytes from which commit; no SLSA level is claimed. See [supply chain](security/SUPPLY-CHAIN.md#release-artifacts).

Every release from 1.6.0 on is a signed tag, and from 1.8.0 on the release workflow publishes only from a tag that GitHub verifies ([ADR-029](adr/ADR-029-release-from-a-signed-tag.md)). GitHub reports the verification of the tag object:

```bash
object="$(gh api repos/KaririCode-PHP/devkit/git/ref/tags/vX.Y.Z --jq .object.sha)"
gh api "repos/KaririCode-PHP/devkit/git/tags/$object" --jq '.object.sha, .verification.verified, .verification.reason'
```

The output must be the commit of the release, `true` and `valid`. From 1.8.0 on a release also carries `kcode.cdx.json`, the CycloneDX 1.5 SBOM of its Composer locks, which `kcode security:dependencies --sbom=kcode.cdx.json` can review.

```mermaid
flowchart TD
    A["Reviewed source and changelog"] --> B["Align version and target tag"]
    B --> C["CI and PHAR smoke"]
    C --> D{"Approved?"}
    D -->|No| A
    D -->|Yes| E["Merge to main"]
    E --> T["Sign and push the tag vX.Y.Z"]
    T --> F["Release workflow promotes the admitted CI PHAR"]
    F --> G["Verify version, digest and consumer smoke"]
    G --> H["Pin release in consumers"]
```

The [release workflow](../.github/workflows/release.yml) accepts a `v*` tag push or completion of CI/Code Quality on main. It publishes a new version only when all of these hold:

- both workflows have succeeded for the exact current main SHA;
- the source version matches the tag;
- the tag `vX.Y.Z` is annotated, points to that SHA and carries a signature that GitHub verifies;
- a nonempty versioned changelog section exists.

Without the tag it publishes nothing and names the tag to push. A lightweight tag, a tag on another commit or a signature that GitHub does not verify fails the run.

The promotion path (since 1.12.0) builds and smoke-tests the candidate in CI.
Release downloads the PHAR, its checksum and SBOM, and the admission report and
attestation bundle from the exact successful main CI run. It checks that the
admission job succeeded on that attempt and that its report binds those bytes to
that run, revision and workflow. It independently verifies the PHAR's CI
attestation. A missing, expired or mismatched candidate stops publication; there
is no rebuild fallback. If the artifacts expire, rerun the full CI workflow for
the same current main revision. A partial rerun does not make artifacts from
another attempt eligible.

The separate publish job executes no project code. It rechecks the file digests,
CI provenance, current main checks and signed tag before publishing, and compares
the downloaded release PHAR with the admitted digest afterward.

The workflow never creates a tag, and a version that already has a release is not republished. Once the version change is on main, a maintainer signs the tag on that commit and pushes it (replace placeholders):

```bash
git tag -s vX.Y.Z -m "KaririCode Devkit vX.Y.Z" REVIEWED_COMMIT
git push origin refs/tags/vX.Y.Z
```

A tag pushed before the gates of its commit finish is published when they pass.

Verify the actual downloaded artifact before updating consumers. Do not move a tag to another commit; publish a corrective version. See [shared-tool migration](quality/shared-quality-migration.md).
