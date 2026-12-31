# ADR-019: CI and release security hardening

**Status:** Accepted — amended by [ADR-029](ADR-029-release-from-a-signed-tag.md): a release is published only from a signed tag that GitHub verifies, and carries its SBOM; amended by [ADR-046](ADR-046-committed-locks.md): both locks are committed
**Date:** 2026-12-08

## Context

At release 1.3.1 the three GitHub Actions workflows of KaririCode Devkit were protected unevenly. CI and Code Quality referenced actions by mutable tags (`actions/checkout@v4`, `shivammathur/setup-php@v2`), ran on `ubuntu-latest`, declared no `permissions`, `timeout-minutes` or `concurrency`, and installed dependencies with Composer plugins enabled. The release workflow already referenced its actions by full commit SHA on `ubuntu-24.04`, but it did not check that a triggering workflow run came from this repository, its publishing job verified the PHAR only against the checksum file built with it, and it kept a job with write access whose only purpose was a cleanup after release 1.3.0. The threat model lists mutable actions, overbroad tokens and artifact replacement as the threats between CI and a release.

## Decision

Harden the three existing workflows without adding a workflow or renaming a job.

### Actions, permissions and runners

- Every action is referenced by a full, immutable commit SHA. CI and Code Quality reuse the references that the release workflow already had, and a reference is checked against its upstream repository before it is changed.
- CI and Code Quality declare explicit read-only repository permissions (`contents: read`), do not persist checkout credentials, run on a fixed runner operating system (`ubuntu-24.04`), set a timeout on every job and cancel a superseded run of the same workflow, event and ref.
- No job runs on `pull_request_target`, and no secret is provided to an untrusted pull request.

### Composer installs

- Explicit Composer installs use `--no-plugins` and `--no-scripts`.
- The resolved project lock and the generated toolchain lock are audited.
- `kcode init`, which the workflows also run, invokes Composer itself. Those flags do not harden its internal provisioning.
- Dependency reproducibility is not claimed: the repository tracks neither `composer.lock` nor `devkit.lock`.

### Release workflow

- A `workflow_run` starts a release candidate only when it comes from a successful push to `main` in the same repository. The checks against the exact `main` revision are preserved, and the publishing job checks both required workflows again.
- The default permissions of the workflow are empty and each job declares its own. The publishing job is the only one with `contents: write`.
- The publishing job compares the SHA-256 values that the candidate job produced for the PHAR and for the release notes with the bytes it downloaded, and requires the checksum file to be exactly the one-line manifest of the PHAR.
- `main` is checked again before publishing.
- The obsolete job with write access that cleaned up a documentation branch, restricted to the already published release 1.3.0, is removed.

## Consequences

- The change is confined to the workflows, the documentation and the acceptance contract; no product code changes. The names of the workflows and of the quality jobs are preserved: the release workflow is triggered by the workflow names, and required status checks refer to the job names.
- These controls are not signed provenance, do not enforce immutable releases, are not branch or ruleset protection and do not guarantee a publication free of races. The digest comparison binds the downloaded files to the candidate job of the same workflow run; it is not an independent signature.
- Artifact attestation was added to CI and to the release workflow afterwards. The jobs that attest hold `id-token: write` and `attestations: write` and run no project code, so the publishing job is no longer the only job with a write permission.
- The following remain outside these controls and need their own review: the images of the GitHub-hosted runners, the Composer version that is resolved when a job runs, the runtime dependencies of the pinned actions, plugin execution through the legacy provisioning of `kcode init`, and the policy of the repository (branch protection, rulesets and token settings, which this decision does not change).
- A change that a maintainer controls in the same repository remains trusted after review.

## References

- [SPEC-012](../spec/SPEC-012-ci-security-hardening.md): the requirements, the pinned action commits and the acceptance checks.
- [Continuous integration](../CI.md): what the workflows of this repository run.
- [Supply-chain assurance](../security/SUPPLY-CHAIN.md): release artifacts, attestation and release admission.
- [Threat model](../security/THREAT-MODEL.md): the boundary between CI and a release.
