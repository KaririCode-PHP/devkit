# Optional npm portal dependency verifier (unreleased)

This is the reference implementation of the `dependencies` control of
Specification 4.10.0 candidate §17.7 (E-097, revision
`515ee3ef16737c56e385c022454f9122cbc9590b`).
It implements the narrowly supported npm 10.9.9 lockfile v3 and CycloneDX 1.5
profile, with Node 22.24.0 and the locked producer 7.0.1. It does not modify the
Composer profile or provide admission on its own.

## Owner-operated deployment

The resources are inert files in the DevKit source and PHAR. Only the
allowlisted five scripts and two producer input files are embedded in the PHAR.
They are not invoked by PHP startup or ordinary PHP quality commands. The owner
must verify the admitted DevKit artifact and materialize these exact files,
including the producer's private manifest and lock, in a protected directory
outside the candidate checkout. No project may enroll its own verifier.

The authorized host must isolate the process, network, filesystem and exclusive
inputs. The bounded PHP executor is not a sandbox. Independently authenticate
the actual Node and npm binaries, npm's transitive executable file closure, the
locked producer's installed closure, helper files, runtime configuration and
every child process. Install the producer in isolation using the committed
lock with lifecycle scripts disabled. Evaluate its file closure by running
`inventory.mjs` with the independently verified Node. Do not establish authority
by trusting a digest computed by the candidate.

Enroll the actual absolute paths and SHA-256 values in the owner-controlled plan:

- `node`, `nodeSha256`, `npm`, `npmSha256`, `npmClosureSha256`,
  `producerClosureSha256`;
- `pins`: every helper (inventory, audit-evidence, verify, scope) by absolute
  path, plus the independently reviewed configuration inputs;
- `inputs`: distinct project and toolchain manifest and lock paths and their
  SHA-256 digests, as `manifest`, `lock`, `manifestSha256`, `lockSha256`;
- `environment`: explicit nonsecret environment, with pinned Node's directory
  first on PATH and its npm link resolving to the enrolled npm entry point.
  Configure isolated HOME, cache, npm user and global configuration and a
  reviewed network policy. Do not inherit candidate environment or credentials.

The separately enrolled PHP `PortalDependencyPlan` and
`PortalDependencyVerifier` bind the plan bytes, execution budget, driver,
roles, evidence directory and tool identities to the exact source/artifact
context. The directory must not exist before invocation. No candidate-owned
configuration is copied to npm. Both manifest/lock pairs are preflighted
before npm starts: unsupported registry URLs, URI/file/git/alias dependency
specifiers, root workspaces, lock links, malformed integrity and contradictory
root dependencies are denied. This is deliberately not a generic npm verifier.

The driver executes both locked installs without lifecycle scripts, both
audits, and the pinned producer and schema validator. It records raw command
results, raw CycloneDX and deterministically scoped CycloneDX. Its independent
reader verifies lock paths, identities, required graph edges, dependency
scopes, declared licenses and distribution digests. Missing optional peers
are distinguished from missing required dependencies. Development and
toolchain scopes are separate. Production graph scope is not a claim that
the static site distributes every such library.

The final report is not an owner-authenticated control record. The protected
host must establish execution provenance and review the actual evidence;
missing or unauthorized evidence cannot permit publication.

## Validation

Run the focused Node tests with the independently verified Node binary:

```text
node --test tests/Integration/PortalNpm/*.test.mjs
```

The fixtures test fail-closed behavior without network access. They do not
replace real locked installation, fresh audit, schema validation, independent
execution or the other seven mandatory controls. Ordinary PHP component
gates continue to apply unchanged.
