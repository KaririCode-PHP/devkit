# ADR-014: Pinned provider admission

**Status:** Accepted
**Date:** 2026-12-08

## Context

The bounded executor ([ADR-013](ADR-013-bounded-provider-execution.md)) controls how a process runs but does not authenticate the file it runs. The binary resolution of the earlier commands ([ADR-004](ADR-004-binary-resolution.md)) can take a tool from the vendor directories of the project or from `PATH`; that is not sufficient for a security provider, because the project or the environment then chooses the executable. A matching checksum verifies the bytes that were selected, not the identity of their publisher.

## Decision

An explicit admission step runs before every bounded execution of a provider in KaririCode Devkit.

- A trusted caller supplies the canonical absolute path of the executable on a Linux host and its SHA-256 digest in lowercase hexadecimal, obtained through a channel that is trusted independently of the file.
- Admission is denied for an invalid pin, a missing file, a path that is not canonical (for example one that goes through a symbolic link), a file that is not regular or not executable, a file with the setuid or setgid bit or writable by group or others, and a file that is empty or larger than 512 MiB.
- Selected metadata of the file is compared before and after hashing. A file that changed, cannot be read or does not match the digest is denied.
- After a denial nothing runs: `PATH` is not searched and no substitute is provisioned.
- The result of admission is kept distinct from the operational outcome of the execution.

The step is for a protected installation directory, a trusted caller and a trusted runtime only. The digest must not be derived from an untrusted checkout, and it must not be computed from the candidate file and then taken as the pin. The earlier commands are unchanged.

## Consequences

- Admission checks integrity. It does not establish the complete provenance of an executable.
- Verifying a path and starting the process afterwards leaves a window between the time of check and the time of use. The metadata comparison is diagnostic; it does not authenticate without races.
- Directory ownership, access control lists, hard links, dynamic loaders, interpreters, libraries, the environment, configuration and the arguments of the provider are not authenticated.
- Hashing is not covered by the deadline of the executor.
- No safe installation, signature verification, version discovery, registry, network retrieval or sandbox is implemented.
- No provisioning of providers was built. The security commands download, install and update no tool: the owner installs each one and supplies its path and digest. An installer would have to obtain a trusted release identity, authenticate the artifact, stage it in protected storage, verify the digest and the relevant dependencies, and admit the result without automatic fallback. SPEC-007 keeps these requirements as considerations, not as planned work.
- The step is a security boundary only for an installation that is protected and immutable independently of Devkit. If an attacker can modify the file or its directory, it must not be used as one.

## References

- [SPEC-007](../spec/SPEC-007-provider-admission.md): the admission contract, its outcomes and the considerations for provisioning.
- [Unified security scan](../security/SECURITY-SCAN.md): what an owner installs and pins for each provider.
- [Foundation scope record](../security/P0-CLOSURE.md): the decision to keep the installation and publication of tools out of Devkit.
