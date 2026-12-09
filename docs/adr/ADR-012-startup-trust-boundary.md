# ADR-012: Explicit startup trust boundary

**Status:** Accepted
**Date:** 2026-12-08

## Context

The `kcode` launcher loads a Composer autoloader and detects the project context before it dispatches a command. Project detection executes `devkit.php`. A command that needs no provisioning, `kcode --version` for example, can therefore still execute PHP that the checkout controls. Disabling provisioning is not enough to run KaririCode Devkit safely in a checkout that is not trusted.

## Decision

The launcher has an explicit refusal mode, the untrusted mode (unreleased). It is decided at the entry point of the trusted launcher, before the Composer autoloader is loaded and before project discovery, configuration and runner registration.

- The mode is selected with `--untrusted`, placed anywhere before a literal `--`, or with `KCODE_UNTRUSTED=1`. Either one is enough, and no command-line option turns the mode off.
- An invalid value of `KCODE_UNTRUSTED` fails closed: any value other than unset, empty, `0` or `1` ends the run with exit code 2.
- The only invocation admitted in untrusted mode is exactly `kcode security:doctor`. It reports the mode and states that no project code was executed and that no security check ran. In the default mode the guard answers the same invocation and reports `legacy-trusted`.
- Every other invocation in untrusted mode is refused with exit code 2, `--help` and `--version` included.
- The legacy mode, which trusts the project, remains the default so that existing use is not broken.

The guard is `src/Core/StartupTrust.php`. The launcher loads it by path from its own package, never from the target checkout, and the guard depends on nothing from the project or from Composer. The mode protects only when the launcher itself can be trusted: an independent PHAR or installation and a trusted PHP runtime are prerequisites. A launcher, a PHP ini file, an `auto_prepend_file` or a shell that the target controls is outside this boundary.

## Consequences

- The mode refuses; it inspects nothing. It is not a sandbox, it does not detect whether a project can be trusted, and it does not make scanning an untrusted project safe. It is one element of the security foundation in [ADR-011](ADR-011-security-architecture.md) and does not complete it.
- `security:doctor` is the only operation in the allowlist. Admitting another one, even one that only reads declarative data, first needs a separate review of path containment, resource bounds and parser safety.
- The contract covers the `kcode` command line. Code that calls the internal classes directly is outside it.
- Project configuration cannot weaken the mode, because the decision is taken before any project file is read.
- Docker mode is not an alternative to the startup boundary: `devkit.php` is executed on the host before a container is involved, and the container is not a sandbox.

## References

- [SPEC-005](../spec/SPEC-005-security-foundation.md): the requirement that the refusal precedes project configuration and provisioning, and its acceptance tests.
- [Threat model](../security/THREAT-MODEL.md): the boundary between a checkout and the command line.
- [CLI reference](../CLI.md): how the mode is selected and what `security:doctor` prints.
