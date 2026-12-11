# SPEC-007: Pinned provider admission

**Version:** 1.0
**Status:** Normative
**Date:** 2026-12-08 (revised 2026-12-10)

## 1. Purpose

This specification defines the check that admits the executable of a security provider before KaririCode Devkit starts it: the file at the configured path has to be the file whose SHA-256 the owner supplied independently. It details requirement F-08 of [SPEC-005](SPEC-005-security-foundation.md).

## 2. Scope

Covers `ExecutableVerifier`, `ExecutableAdmission`, `PinnedProviderExecutor` and `ProviderPin` in `src/Security/`. They exist since 1.4.0, except `ProviderPin` (since 1.5.0): in 1.4.0 `execute()` took the path, the digest and the two budgets as separate arguments.

Admission is explicit and pinned. An installation of the tool that is protected independently is a prerequisite the caller meets: Devkit installs no provider (§7). The orchestrator of [SPEC-014](SPEC-014-security-orchestration.md) starts every provider through this check, and `kcode security:release` admits the GitHub CLI the same way ([Supply-chain assurance](../security/SUPPLY-CHAIN.md)).

## 3. Interface

```php
// illustrative: an excerpt, not a program
public function verify(string $path, string $sha256): ExecutableAdmission

public function execute(ProviderPin $pin, array $arguments, string $directory, array $environment): ExecutableAdmission|BoundedResult
```

`ProviderPin` has three public properties: `path`, the executable, `sha256`, the digest it is admitted by, and `budget`, the `ExecutionBudget` of the run ([SPEC-006](SPEC-006-bounded-provider-execution.md)).

`ExecutableVerifier::verify()` returns one admission outcome (§5). `PinnedProviderExecutor::execute()` returns that outcome when it is not `verified`, and otherwise the `BoundedResult` of the run ([SPEC-006](SPEC-006-bounded-provider-execution.md)). Neither value is a pass of a security policy.

## 4. Requirements

| ID | Requirement | Acceptance |
|---|---|---|
| AD-01 | The host is Linux, the path is absolute and canonical, and the pin is a SHA-256 of 64 lowercase hexadecimal characters. | Fixtures for an invalid digest, a relative path, a missing file and a symbolic link. |
| AD-02 | The file is a regular executable file. A file with the setuid or setgid bit, a file writable by group or others, and a file outside 1 to 536870912 bytes are rejected. | Fixtures for the mode, a directory and the size. |
| AD-03 | After hashing, `dev`, `ino`, `mode`, `uid`, `gid`, `size`, `mtime`, `ctime` and the canonical path are checked again. | Review of the metadata check. Race testing remains open. |
| AD-04 | The computed digest is compared with the expected digest. A mismatch and a read failure are rejected. | Fixtures with the approved file and with an altered file. |
| AD-05 | After a denial nothing is executed, `PATH` is not searched and nothing is installed. | A sentinel file is absent after the rejection. |
| AD-06 | A verified provider is handed to the bounded executor, and its operational outcome is returned unchanged. | The sentinel exists only after admission, and the non-zero exit code of a completed run is preserved. |

## 5. Admission outcomes

The checks run in this order, and the first one that fails gives the outcome:

| Outcome | Cause |
|---|---|
| `invalid_pin` | The host is not Linux, the path is not absolute or holds a NUL byte, or the pin is not 64 lowercase hexadecimal characters. |
| `missing` | The path does not exist. |
| `unsafe_path` | The path is not canonical: `realpath()` returns another path, for example because of a symbolic link or a `.` segment. |
| `unsafe_mode` | The file is not a regular file, is not executable, has the setuid or setgid bit, is writable by group or others, or has a size outside 1 to 536870912 bytes. |
| `changed` | The metadata or the canonical path differ after hashing. |
| `unreadable` | The file could not be hashed. |
| `digest_mismatch` | The SHA-256 of the file differs from the pin. |
| `verified` | Every check passed. |

## 6. Limits

- Only one scenario is supported: a tool installation that is protected independently.
- No signature and no issuer is validated.
- Verification and execution are not atomic: the file can change between the check and the start.
- The integrity of the dependencies and of the runtime behind the executable is not checked.
- The permissions of the directories on the path are not assessed.
- Admission is not a sandbox.

## 7. Provisioning

Devkit has no installer for providers and provisions none implicitly. The owner installs each tool: the commands built on the foundation do not download, install or update a tool ([Unified security scan](../security/SECURITY-SCAN.md)). The earlier commands are unchanged.

The draft of this specification listed what a provisioning step would have to do. None of it is implemented, and these considerations are not requirements of this specification. They are kept as constraints on any such step:

1. Resolve an approved provider id, version, platform, architecture and trusted release identity from a declarative policy the owner controls.
2. Resolve a pinned digest and, where available, verify signature and provenance against explicit trust roots. Refuse missing or invalid trust evidence.
3. Authorize network retrieval explicitly. Never download or execute a substitute implicitly.
4. Stage in private protected storage. Validate the archive type, bounded extraction, path containment and the policy for symbolic and hard links before publication.
5. Verify the staged executable and the relevant runtime artifacts. Publish atomically into a protected installation root with safe permissions, without overwriting an admitted version.
6. Record the provider identity, version, digest, verification evidence, source and install transaction. Reject an incomplete transaction and roll back on failure.
7. Validate again at admission. Address the gap between check and use through immutable storage backed by the operating system, or through a separately reviewed execution design that resists races.

Established package managers and the signature and provenance tooling of the upstream projects are preferred to an installer or a trust service of Devkit's own.

## 8. Acceptance

```bash
php bin/kcode test --filter=PinnedProviderExecutorTest
php tests/security-regression.php
php tests/security-orchestrator.php
```

`PinnedProviderExecutorTest` holds the fixtures of AD-01, AD-04, AD-05 and AD-06, and the mode and directory fixtures of AD-02. Both scripts check that a wrong pin blocks a run.

No test covers the size bounds of AD-02, and none produces the outcomes `changed` or `unreadable`: AD-03 rests on review.

## 9. References

- [ADR-014](../adr/ADR-014-pinned-provider-admission.md): the decision behind pinned admission.
- [SPEC-005](SPEC-005-security-foundation.md): the requirements of the foundation and its limits.
- [Unified security scan](../security/SECURITY-SCAN.md): what the admission requires of an installed tool, and what a pin does not establish.
- [Foundation scope record](../security/P0-CLOSURE.md): the approved scope of admission and what it excludes.
