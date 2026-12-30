# ADR-029: A release is published from a signed tag that GitHub verifies, with its SBOM

**Status:** Accepted — amended by [ADR-046](ADR-046-committed-locks.md): the SBOM describes the committed locks
**Date:** 2026-12-11

## Context

§32.2 of the KaririCode Specification says that a release is a signed tag (`git tag -s`) on the revision
whose gates passed, and that every release has a CycloneDX 1.5 document generated from the locks.

The release workflow of [ADR-019](ADR-019-ci-security-hardening.md) published a version as soon as its
change reached `main` and both gates passed. When no tag existed, `gh release create --target` created
one, and such a tag is lightweight: no signature, no tagger, nothing that says who released. Most tags of
the devkit are lightweight, among them v1.5.0. v1.6.0 and v1.7.0 were lightweight too, and on 2026-12-11
the maintainer replaced each with a tag signed on the same commit. The commits, the releases and their
PHARs did not change.

The documentation portal pins a component by its tag only when the tag is annotated, names the pinned
commit and carries a signature that its allowed signers accept, so a lightweight tag of the devkit cannot
be pinned there.

CI builds an SBOM for the candidate of every `main` revision, `kcode.cdx.json`, and the release admission
reads it. The release itself published the PHAR, its checksum and the attestation bundle, without the
SBOM.

## Decision

- The release workflow publishes version X.Y.Z only from the tag `vX.Y.Z` when all of these hold:
  - the tag is annotated;
  - it points to the revision whose gates passed;
  - GitHub verifies its signature, as `verification.verified` of the tag object reports.
- Without that tag the version waits: the run publishes nothing and says which tag to push. A
  lightweight tag, a tag on another commit or a signature that GitHub does not verify fails the run.
- The workflow never creates a tag. Before `gh release create --verify-tag`, the publishing job checks
  that the tag still names the same tag object, on the same revision, with a verified signature.
- The candidate job writes the SBOM of the release after the PHAR and its checksum, so it cannot change
  their bytes:
  - `composer install` runs without scripts and plugins;
  - `kcode sbom` then runs with `COMPOSER_ROOT_VERSION` set to the version;
  - `jq` checks that the document is CycloneDX 1.5, names that version and lists components.

  Its SHA-256 travels to the publishing job like the digests of the PHAR and of the notes. The release
  publishes it as `kcode.cdx.json`.
- A maintainer signs the tag with `git tag -s vX.Y.Z -m "KaririCode Devkit vX.Y.Z" <commit>` once the
  version is on `main`, and pushes it.

## Consequences

- A version change merged into `main` publishes nothing until a maintainer pushes its signed tag. A tag
  pushed before the gates finish is picked up when they finish.
- GitHub verifies a signature against the keys of the GitHub account of the tagger. Any account that may
  push a tag and has a signing key registered can therefore release. Limiting who may create `v*` tags
  is a ruleset of the repository, which this decision does not change. The documentation portal checks
  the key against its own allowed signers.
- No Composer lock is committed, so the SBOM describes the resolution of the release run, as the SBOM of
  the CI candidate does. It lists no runtime component, because the devkit has none. It lists the
  development packages and the toolchain as excluded from what ships.
- The SBOM is not attested on its own. A digest binds its bytes to the candidate job, as for the release
  notes.
- Tags published before this decision keep their form.

## References

- [ADR-019](ADR-019-ci-security-hardening.md): the hardening of the workflows that this decision amends.
- [SPEC-012](../spec/SPEC-012-ci-security-hardening.md): the requirements of the release workflow.
- [Releases](../RELEASES.md): how to release and how to verify a release.
- KaririCode Specification 4.6.0, §32.2 (E-057).
