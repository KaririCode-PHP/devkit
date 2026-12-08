# ADR-019: CI and release security hardening

Status: Proposed; implementation candidate. Date: 2026-12-08.

## Decision

Reuse the full immutable action commit references already used in the release workflow. Check these commits against their upstream repositories before change. Use explicit read-only repository permissions for CI, nonpersistent checkout credentials, fixed runner OS family, job timeouts, and cancellation of superseded runs for the same workflow/event/ref. Do not run pull_request_target jobs or provide secrets to untrusted pull requests.

Use --no-plugins and --no-scripts for explicit Composer installs, audit the resolved project lock and the generated toolchain lock. Existing CLI init can invoke Composer itself; its internal provisioning is not hardened by these direct flags. Do not claim dependency reproducibility: the repository currently does not track composer.lock or devkit.lock.

Require the release candidate's workflow_run to come from a successful main push in the same repository, preserve exact-main gates, and recheck both required workflows in the publisher. Default release permissions are empty and assigned per job; only publisher has write access. Compare the candidate-produced SHA-256 outputs for PHAR and release notes with the downloaded bytes and require the exact single-file checksum manifest. Recheck main before publishing. Remove obsolete write-enabled documentation cleanup job restricted to the already-published 1.3.0 release.

## Consequences

Changes are confined to workflows, documentation and acceptance contracts. Existing workflow and quality job names are preserved. These controls are not signed provenance, immutable-release enforcement, branch/ruleset protection or a race-free publication guarantee. GitHub-hosted images, Composer version resolution, upstream action runtime dependencies, plugin execution through legacy provisioning and repository policy still require review. Same-repository maintainer-controlled changes remain trusted after review. See [SPEC-012](../spec/SPEC-012-ci-security-hardening.md).
