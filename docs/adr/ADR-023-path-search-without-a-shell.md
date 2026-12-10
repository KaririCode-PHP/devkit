# ADR-023: Tools are found on PATH without a shell

**Status:** Accepted
**Date:** 2026-12-10

## Context

ADR-004 resolves a tool in three tiers. Its third tier, the global `PATH`, ran
`shell_exec('command -v <name>')`, and `ComposerResolver` and `ComposerAuditRunner` ran the same command
for Composer. Each call needed a Psalm suppression of `ForbiddenCode`, against the rule of AGENTS.md that
the analysers run without one, and each started `/bin/sh` to answer a question PHP answers itself. The
shell also searches an empty or relative entry of `PATH` from the working directory, which is usually the
project `kcode` runs on.

ADR-004 also has the Composer audit look at the global `PATH` first. The audit did not read
`COMPOSER_BINARY`, although `docs/ARCHITECTURE.md` says it resolves Composer as that variable describes,
and `ComposerResolver` honors it for the commands that install the toolchain.

## Decision

- `ExecutableSearch::onPath()` searches the directories of `PATH` in order for an executable file of the
  given name, as `command -v` does, without starting a shell. It skips an empty or relative entry, and it
  finds nothing for a name that holds a `/`.
- The third tier of `ProcessExecutor::resolveBinary()` and the `PATH` step of `ComposerResolver` use it.
  Nothing in `src/` calls `shell_exec`, and Psalm runs without a suppression.
- On the host, `ComposerAuditRunner` runs the Composer that `COMPOSER_BINARY` names when it is
  executable, then `composer` on `PATH`, then the vendor binary. In container mode it still runs the
  `composer` of the container.

## Consequences

- A tool or a Composer that only an empty or relative entry of `PATH` reaches, such as `.`, is no longer
  found. A file of the project cannot run in place of a tool because of how `PATH` is written. Such a
  tool is reached through an absolute entry of `PATH` or, for Composer, through `COMPOSER_BINARY`.
- `kcode security` runs the Composer that `COMPOSER_BINARY` names. A setup that set the variable for the
  toolchain and kept another Composer first on `PATH` now audits with the one the variable names.
- The search does not see shell aliases, functions or builtins, which `command -v` reported; `proc_open`
  could not start any of them.
- Windows stays out of scope, as in ADR-004.

## References

- [ADR-004](ADR-004-binary-resolution.md): the three-tier binary resolution this amends.
- [SPEC-003](../spec/SPEC-003-tool-runner.md): the tool runner and the binary resolution.
- [Configuration](../CONFIGURATION.md#environment-variables): `COMPOSER_BINARY`.
