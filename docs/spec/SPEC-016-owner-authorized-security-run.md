# SPEC-016: Owner-authorized security runs

Version: draft 0.1. Protected Linux host, PHP 8.4+, ext-sodium. Follow-up to SPEC-015.

## Authorization

The caller must independently trust the owner public key. OwnerAuthorization.payload produces the bytes an owner signs externally with Ed25519. Encoding is the ASCII domain kcode-owner-authorization-v1 followed by a NUL and compact JSON in fixed order: schema_version, revision, source_sha256, dirty (false), configuration_sha256, policy_sha256, evidence_public_key (hex). Revision is a declared Git SHA-1 or SHA-256 identifier, source digest is the measured exported tree, configuration and policy digests are over the exact supplied document bytes. Documents are bounded to 64 KiB each. Keys are raw 32-byte public keys; signatures are 128 lowercase hexadecimal characters. Owner and executor keys must differ.

OwnerAuthorization.verify checks the signature before loading the configuration and policy; malformed or unsigned substitutions fail closed. No project policy discovery or merging. Owner signature attests the association of revision and export, not that Git independently produced that export, nor the authenticity of an upstream tool publisher. The approved configuration contains the pinned tools.

## Execution and acceptance

AuthorizedSecurityRun.execute requires an admitted authorization object, protected source export, trusted adapters and the authorized executor secret key. Verify key correspondence before executing providers, measure before and after, and sign the resulting canonical evidence. The signing key is not passed in provider arguments or environment; same-user process and memory access are not isolated by this API.

AuthorizedSecurityRun.accept checks the evidence signature with the authorized executor key, verifies the expected context and independently supplied run ID, recomputes the decision, then consumes the run in a protected persistent local replay store. Both valid passing and valid failing results are consumed. Invalid signatures or context do not consume a run. Verify returns the recomputed decision or throws; exceptions never mean approval. This is not authorization for a downstream action.

The evidence context binds normalized policy/configuration rather than the raw owner authorization bytes. Exact owner document identity is authenticated at authorization time. Equivalent normalized documents can yield the same evidence context. Trust roots, signing services, expected run delivery, revocation, expiration, key rotation and replay durability remain caller-managed. No hostile-process isolation, automatic upstream publisher authentication or independent Git attestation is claimed.

## Validation

Run php tests/security-authorization.php alongside the three existing preflights. 18 new explicit checks and 82 preceding checks passed locally in PHP 8.4.24 with ext-sodium. The regression includes substitution of revision, source, configuration, policy and signer; wrong owner and signer keys; invalid signature and run ID; replay; authentic failed evidence; changed source. Synthetic provider only. Full new-revision CI remains required.
