# Provenance reference attestation

`gh_2.106.1_linux_amd64.tar.gz.sigstore.json` is the public GitHub artifact attestation of one release
file of the GitHub CLI: a Sigstore bundle with SLSA build provenance, signed through the public-good
Sigstore instance. It is a real attestation of a third-party artifact, so the release gate
(`kcode security:release`) can be tested with an actual GitHub CLI and the actual trust roots, without
permission to attest anything. Nothing in it is secret.

| Property | Value |
|---|---|
| Attested file | `gh_2.106.1_linux_amd64.tar.gz` of the [GitHub CLI v2.106.1 release](https://github.com/cli/cli/releases/tag/v2.106.1), SHA-256 `1bbab1a7006c882dcfb729ea48dd592958b0a681b38da26692018f941955266d` |
| Bundle | SHA-256 `1b85551b3538a7e99af1c86785d11c4cad6c55cc5c245578cb9c59403f14593a`, media type `application/vnd.dev.sigstore.bundle.v0.3+json` |
| Predicate type | `https://slsa.dev/provenance/v1` |
| Repository | `cli/cli` |
| Source revision | `9171e63e7e6028db976bd064d9f65ce62c93d2ff` on `refs/heads/trunk` |
| Signer | `https://github.com/cli/cli/.github/workflows/deployment.yml@refs/heads/trunk`, GitHub-hosted runner |
| Workflow run | `https://github.com/cli/cli/actions/runs/47232517994/attempts/1` |

It was obtained on 2026-12-08 with GitHub CLI 2.106.1:

```bash
gh attestation download gh_2.106.1_linux_amd64.tar.gz --repo cli/cli
```

That command writes one bundle for each line; the file here is the line whose predicate type is SLSA
build provenance. The attested archive is not stored: `tests/supply-chain-real.php` takes it as
`--archive` and refuses a file with another SHA-256. The archive also holds the GitHub CLI executable
the test runs, so one pinned download serves as the tool and as the artifact.

The bundle verifies for as long as the Sigstore trust root keeps the certificate authority and the
transparency log of the time it was signed. If that ever ends, replace the file and the values above
with the attestation of a newer release; the test reads the expected values from its own constants.
