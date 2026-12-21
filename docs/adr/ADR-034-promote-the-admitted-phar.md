# ADR-034: Publish the PHAR admitted by main CI

**Status:** Accepted (unreleased)
**Date:** 2026-12-21

## Context

A source revision can produce different PHAR bytes in two independent builds. In
v1.11.0, the main CI admission and the signed-tag release attestation referred
to different PHAR digests, even though both builds were from the same commit.
Build provenance for the published bytes does not prove that they passed the
earlier admission.

## Decision

Keep the signed-tag, current-main and successful-check requirements of
[ADR-029](ADR-029-release-from-a-signed-tag.md). The release workflow promotes the
PHAR, checksum, CycloneDX SBOM and original attestation from the successful main
CI push run for the signed revision. Require a successful admission job and an
admission report bound to those files, that revision and the exact run attempt.
Independently verify the CI attestation before uploading. Verify the uploaded PHAR
against the admitted digest after publication.

Only CI can attest the candidate. The release workflow does not build or run the
PHAR. Its publication job uses a write token but does not check out or run
project code. Missing or expired CI artifacts stop publication; there is no
rebuild fallback. This decision does not modify historical releases.

## Alternatives

A reproducible rebuild can help diagnose differences, but the release would
still need to check the equality of the actual bytes. Repeating all admission
gates in the release workflow would qualify a new build but duplicate the CI
gates. Promoting the bytes already admitted removes both problems.

## Verification

The release verification fixture accepts a matching report and rejects changed
bytes, even with a recomputed checksum and unchanged revision. It also rejects
missing reports and wrong attempts, revisions, control results or SBOMs. CI
continues to verify real attestations and exercises the release admission gate.
The first eligible release must demonstrate end-to-end promotion; no test
fixture is evidence of a published release.
