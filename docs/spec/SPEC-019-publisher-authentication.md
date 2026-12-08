# SPEC-019: Publisher-authenticated offline provisioning

Version: draft 0.1. Protected Linux host, PHP 8.4+, ext-sodium.

## Contract

PublisherManifest.payload constructs the exact bytes a publisher signs externally with Ed25519: ASCII domain kcode-publisher-artifact-v1, NUL, compact JSON in fixed field order (schema_version, publisher, provider, version, os, architecture, sha256). Publisher and provider identifiers use lowercase ASCII identifiers, version is a restricted label, platform is Linux x86_64 or aarch64, digest is lowercase SHA-256. The signature is 128 lowercase hexadecimal characters; the independently trusted public key is 32 binary bytes. This is a DevKit-specific detached assertion, not a standard upstream manifest parser, Sigstore bundle or SLSA attestation.

PublishedToolProvisioner.install takes the independently owner-approved SecurityConfiguration, provider identifier, independently trusted publisher identity and public key for that provider, detached signature, protected store root and local artifact path. Reconstruct the expected payload from the approved version/digest, expected publisher/provider and host architecture; verify signature before staging any artifact. Require the configured destination to equal the digest-addressed store path. Delegate content verification and atomic no-overwrite publication to ProtectedToolStore. Reject absent providers, substituted claims, wrong key, malformed signature, wrong bytes and unsafe storage; do not download, extract archives, discover keys or fall back. A repeated installation with matching approved bytes is idempotent.

## Trust boundary

The caller MUST authenticate the configuration and independently bind each provider to its publisher identity and public key; never accept these from the same untrusted download. Public keys are not yet embedded in OwnerAuthorization or a persistent trusted registry. This API authenticates assertions only against the selected key. The existing lower-level store and execution APIs are unchanged; the new authenticated installation path is explicit, not enforced universally. The signed evidence does not attest that this provisioning route was used. No automatic upstream integration, publisher certificate validation, provenance of dependencies/interpreters, key rotation, expiry, revocation or anti-rollback beyond exact owner-approved version and digest. No claim of real vendor endorsements. The protected filesystem and trusted-runtime prerequisites in SPEC-015 remain mandatory.

## Validation

Run php tests/security-publisher.php in addition to previous preflights. PHP 8.4.24 with ext-sodium: 18 explicit checks passed with synthetic publisher keys and a local fixture executable; seven local preflights total 158 checks. Five positive cgroup kernel tests remain skipped without delegation. Full CI on the new revision is required.
