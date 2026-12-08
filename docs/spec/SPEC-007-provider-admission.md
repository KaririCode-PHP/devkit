# SPEC-007: Pinned provider admission

Version: draft 0.2. F-08 / essential P0.7–8: explicit pinned admission; independently protected tool installation is a caller prerequisite.

| ID | Contract | Acceptance |
|---|---|---|
| AD-01 | Linux, absolute canonical path and 64 lowercase hexadecimal SHA-256 characters | Invalid digest, relative path, missing file and symlink fixtures |
| AD-02 | Regular executable; reject setuid/setgid, group/world writable and files outside 1–536870912 bytes | Mode, directory and size fixtures |
| AD-03 | Recheck dev, ino, mode, uid, gid, size, mtime, ctime and canonical path after hashing | Metadata-change review; race testing remains open |
| AD-04 | Compare expected digest with computed digest; reject mismatch or read failure | Approved and altered-file fixtures |
| AD-05 | No execution after denial, no PATH fallback or implicit install | Sentinel file absent after rejection |
| AD-06 | Delegate verified provider to bounded executor; preserve its actual operational outcome | Sentinel exists only on admission; nonzero completed exit preserved |

Admission outcomes: verified, invalid_pin, missing, unsafe_path, unsafe_mode, unreadable, digest_mismatch, changed. PinnedProviderExecutor returns a denial enum or BoundedResult; neither is a security-policy pass. Only the independently protected installation scenario is supported. No signature or issuer validation, atomic verify-and-execute guarantee, dependency/runtime integrity, directory-permission assessment or sandbox.

## Future supply-chain provisioning considerations (P2; not implemented)

1. Resolve an approved provider ID, version, platform, architecture and trusted release identity from owner-controlled declarative policy.
2. Resolve a pinned digest and, where available, verify signature and provenance against explicit trust roots. Refuse missing or invalid trust evidence.
3. Explicitly authorize network retrieval; never download or execute a substitute implicitly.
4. Stage in private protected storage. Validate archive type, bounded extraction, path containment and symlink/hardlink policy before publication.
5. Verify staged executable and relevant runtime artifacts; publish atomically into a protected installation root with safe permissions and no overwrite of an admitted version.
6. Record provider identity, version, digest, verification evidence, source and install transaction; reject incomplete transactions and roll back on failure.
7. Revalidate at admission; address TOCTOU through OS-backed immutable storage or a separately reviewed race-resistant execution design.

These are future considerations, not P0 acceptance requirements. Prefer established package managers and upstream signature/provenance tooling rather than a DevKit installer or trust service. The P0 gate admits a preinstalled protected executable against an independently trusted digest and never provisions implicitly. Keep legacy CLI unchanged. Real scanners are P1.
