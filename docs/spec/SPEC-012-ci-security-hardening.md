# SPEC-012: CI and release security hardening

**Version:** 1.0
**Status:** Normative
**Date:** 2026-12-08 (revised 2026-12-30)

## 1. Purpose

This specification states the security requirements of the GitHub Actions workflows of the KaririCode Devkit repository: how actions are referenced, which permissions the jobs hold, how dependencies are installed and audited, and how a release candidate reaches publication.

## 2. Scope

Covers `.github/workflows/ci.yml` (`CI`), `.github/workflows/code-quality.yml` (`Code Quality`) and `.github/workflows/release.yml` (`Release`). It concerns the workflows of this repository, not the workflow of a project that uses Devkit.

The requirements describe the workflows on `main`. They changed after release 1.3.1, and 1.4.0 is the first release that the release workflow publishes in this form.

## 3. Requirements

| ID | Requirement | Acceptance |
|---|---|---|
| CI-01 | Every external action is referenced by the full commit SHA of its upstream repository. | Inspect every `uses:` entry and validate the commits upstream. |
| CI-02 | `CI` and `Code Quality` grant `contents: read`, a checkout does not persist credentials, and no workflow is triggered by `pull_request_target`. | Inspection of the workflows and checks of the actual permissions. |
| CI-03 | Every job has an explicit timeout, and `CI` and `Code Quality` cancel a superseded run of the same workflow, event and ref. | Inspection of the workflows, and observation of superseded runs. |
| CI-04 | An explicit install disables Composer scripts and plugins, and the resolved project lock and the generated toolchain lock are audited. | CI runs and the dependency report. |
| CI-05 | The PHAR smoke tests exercise the startup trust diagnostic and expect the refusal code `2`. | An actual PHAR run in CI. |
| CI-06 | A release starts from a successful `workflow_run` of a push to `main` in the same repository, or from an eligible tag push. The exact `main` revision, both gates and the signed tag of the version are required. | Positive and negative tests of release events. |
| CI-07 | The default permissions of `Release` are empty, the candidate job reads, the publishing job writes, and no obsolete branch cleanup job exists. | Review of the workflow and of the repository permissions. |
| CI-08 | The candidate job exports the digests of the PHAR, of the release notes and of the SBOM. The publishing job requires the exact checksum manifest and the expected bytes, and rejects a missing file and a symbolic link. | Isolated shell tests and the actual artifact handoff. |
| CI-09 | The publishing job checks the conclusions of both workflows and the current `main` again before it publishes. | An integration test against the GitHub API. |
| CI-10 | The workflow names `CI` and `Code Quality` are preserved, and each check runs in one of them only. | Review of the diff. |
| CI-11 | `Release` publishes only from the annotated tag `v<version>` on the revision, whose signature GitHub verifies; it checks the tag again before publishing and never creates a tag. | The tag check run against the tags of the repository, and the run of a release. |
| CI-12 | Every release carries the CycloneDX 1.5 SBOM of its locks, `kcode.cdx.json`. | The assets of a release. |

## 4. How the workflows meet the requirements

### 4.1 Pinned actions

The workflows use these actions, each at one commit (CI-01):

| Action | Commit |
|---|---|
| `actions/checkout` | `3d3c42e5aac5ba805825da76410c181273ba90b1` |
| `shivammathur/setup-php` | `f3e473d116dcccaddc5834248c87452386958240` |
| `actions/upload-artifact` | `043fb46d1a93c77aae656e7c1c64a875d1fc6a0a` |
| `actions/download-artifact` | `d3f86a106a0bac45b974a628896c90dbdf5c8093` |
| `actions/attest` | `1e69f48acb82d1966a394da916b4c1698aa569d6` |

The commits of `actions/checkout`, `shivammathur/setup-php`, `actions/upload-artifact` and `actions/download-artifact` are the ones the release workflow of 1.3.1 already used, and the draft of this specification recorded that they were verified through the commit API of their upstream repositories. `actions/attest` came with the attestation jobs. The pins do not claim that these are the latest versions or that the actions were audited.

### 4.2 Permissions

`CI` and `Code Quality` declare `contents: read` for the workflow, and every checkout sets `persist-credentials: false` (CI-02). One job of `CI`, `Release Candidate Attestation`, replaces the workflow permissions with `id-token: write` and `attestations: write`: it runs for a push to `main` only, checks out no code and attests the candidate that another job built.

`Release` declares `permissions: {}` (CI-07). Its candidate job holds `contents: read` and `actions: read`, its attestation job `id-token: write` and `attestations: write`, and its publishing job `contents: write` and `actions: read`.

### 4.3 Timeouts and cancellation

Every job sets `timeout-minutes` (CI-03). Both `CI` and `Code Quality` set the concurrency group to `${{ github.workflow }}-${{ github.event_name }}-${{ github.ref }}` with `cancel-in-progress: true`. `Release` uses the group `devkit-release` and does not cancel a run in progress.

### 4.4 Dependencies

The `composer install` steps pass `--no-scripts --no-plugins` (CI-04). `Code Quality` audits the project lock with `composer audit --locked --no-plugins --no-scripts --format=plain`, and `CI` audits the toolchain lock with the same options and `--working-dir=.kcode`.

`Code Quality` runs only these checks: the validation of `composer.json`, the platform requirements and the audit of the project lock. `CI` runs the style check, static analysis and every other check on the code (CI-10). Until 2026-12-10, `Code Quality` also ran the style check and static analysis, which `CI` already ran.

Both locks are committed since 1.16.1 ([ADR-046](../adr/ADR-046-committed-locks.md)): `composer install` installs what `composer.lock` names, and `kcode init` what `devkit.lock` names. `kcode init`, which the workflows also run, installs the toolchain through the provisioning of Devkit. This specification does not assert that this installation runs without Composer plugins.

### 4.5 PHAR smoke tests

`CI` and `Release` run `php build/kcode.phar --untrusted security:doctor`, and then require exit code `2` from `php build/kcode.phar --untrusted --version` (CI-05, [SPEC-005](SPEC-005-security-foundation.md)).

### 4.6 Release

The candidate job runs for a tag push `v*`, or when `CI` or `Code Quality` completed successfully for a push to `main` of the same repository (CI-06). It builds a candidate only when all of these hold:

- its revision is the current `main`;
- on a tag push, the tag is `v` followed by the version in `src/Core/Devkit.php`;
- no release of that tag exists;
- the tag is annotated, points to the revision, and GitHub verifies its signature (CI-11). Without the
  tag the run publishes nothing and names the tag to push; a lightweight tag, a tag on another commit or a
  signature that GitHub does not verify fails the run;
- the latest push run of `ci.yml` and of `code-quality.yml` for the revision concluded with `success`;
- `CHANGELOG.md` has a section for the version that is not empty.

After the PHAR and its checksum, the candidate job writes the SBOM of the release (CI-12): `composer install` without scripts and plugins, then `kcode sbom` with `COMPOSER_ROOT_VERSION` set to the version, and `jq` checks that the document is CycloneDX 1.5, names that version and lists components. The toolchain lock comes from the `kcode init` of the smoke tests.

The candidate job exports `tag_object`, `phar_sha256`, `notes_sha256` and `sbom_sha256` as job outputs (CI-08). The publishing job requires `kcode.phar`, `kcode.phar.sha256`, `kcode.phar.sigstore.json`, `kcode.cdx.json` and `release-notes.md` as regular files that are not symbolic links, compares the checksum manifest byte for byte with the expected line, compares the three digests and verifies the attestation of the PHAR with `gh attestation verify`. It then checks both workflow conclusions again, and it compares the revision with the current `main` at its start and once more immediately before `gh release create` (CI-09). Twice, before checking for an existing release and immediately before `gh release create`, it requires the tag to name the same tag object, on the revision, with a verified signature; `gh release create --verify-tag` publishes from that tag and creates none (CI-11).

### 4.7 Names

The jobs `Quality Pipeline` and `PHAR Build Smoke Test` of `CI`, and `Dependency Validation`, `Security Audit` and `Quality Summary` of `Code Quality`, keep the names they had in 1.3.1 (CI-10).

## 5. Limits

- The digest check through job outputs binds the downloaded artifact to the candidate of the same trusted workflow run. It is not a signature that is authenticated independently. The attestation the publishing job verifies is one: [Supply-chain assurance](../security/SUPPLY-CHAIN.md) describes what it establishes.
- The digest of the release notes applies before the publishing job appends its fixed installation instructions.
- The checksum manifest stays compatible with `sha256sum -c`.
- The workflows change no branch rule, no ruleset and no token setting of the repository.
- GitHub verifies the signature of a tag against the keys of the GitHub account of its tagger. The
  workflow does not restrict which account signs: a ruleset that limits who may create `v*` tags is a
  setting of the repository.

## 6. Acceptance

The requirements are checked by inspection of the three workflow files and of their runs:

```bash
grep -n 'uses:' .github/workflows/*.yml
grep -n -E 'permissions|persist-credentials|timeout-minutes|cancel-in-progress|pull_request_target' .github/workflows/*.yml
```

The workflow runs of the revisions that introduced these requirements are listed in the record under References. The `PHAR Build Smoke Test`, `Release Candidate Attestation` and `Release Candidate Admission` jobs of `CI` assemble, attest and admit a candidate for every push to `main` without publishing it.

The tag check of the candidate job was run, extracted from the workflow, against the tags of the repository on 2026-12-11. It admits the signed tags v1.6.0 and v1.7.0. It refuses v1.5.0, a lightweight tag, and v1.7.0 when another commit is expected. It waits when the tag does not exist (CI-11).

Three parts of the acceptance have no check in the repository:

- The handoff from the candidate job to the publishing job of `Release` runs only when a release is published.
- Branch protection and required checks are settings of the repository. Testing them needs the authorization of the maintainer.
- No workflow linter runs in the repository. A local shell fixture can prove a single manifest check only.

## 7. References

- [ADR-019](../adr/ADR-019-ci-security-hardening.md): the decision behind the hardening and what it does not provide.
- [ADR-029](../adr/ADR-029-release-from-a-signed-tag.md): a release is published from a signed tag that GitHub verifies, with its SBOM.
- [Continuous integration](../CI.md): a pinned workflow for projects that use Devkit, and the workflows of this repository.
- [Supply-chain assurance](../security/SUPPLY-CHAIN.md): what a release carries, the attestation of the PHAR and how to verify a download.
- [Foundation scope record](../security/P0-CLOSURE.md): the workflow runs of the revisions that introduced these requirements.
