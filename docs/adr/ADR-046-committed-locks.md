# ADR-046: Devkit commits its locks

**Status:** Accepted
**Date:** 2026-12-30

## Context

§19.6 of the KaririCode Specification installs the tools of a component from exact versions in `devkit.php` and from
a committed `devkit.lock`, and §29.1 runs every check with that toolchain. §32.1 asks for both locks, the one of the
project and the one of the tools.

Devkit committed neither. [ADR-019](ADR-019-ci-security-hardening.md) said that it claims no reproducible dependencies,
and [ADR-021](ADR-021-devkit-gates-itself.md) kept it so on purpose: CI resolved the newest tools on each run, and a
tool release that broke a gate showed up here first. The price was that no run could be repeated. A quality record
named the versions of one run, and the next run of the same commit could use others.

## Decision

- `devkit.php` pins the exact version of each tool, and `devkit.lock` pins the graph of their dependencies.
- `composer.lock` is committed. It pins what `composer install` puts into `vendor/`, the bundled
  `kariricode/contract` included.
- A new version of a tool or of a dependency comes in a change of its own that updates the lock and passes the gates.

This replaces what ADR-019, ADR-021, [ADR-022](ADR-022-coverage-of-launcher-processes.md) and
[ADR-029](ADR-029-release-from-a-signed-tag.md) say about versions that CI resolves on each run. The workflows do
not change: `composer install` and `kcode init` use a lock that is there.

## Consequences

- The same commit is measured with the same tools, on a workstation and in CI, and a quality record can be repeated.
- The SBOM of a release describes the committed locks, not the resolution of the run that wrote it.
- A tool release that breaks a gate shows up when the lock is updated, no longer on the next run of CI.
- Both locks are audited on each run as before. An advisory for a locked version fails CI until the lock is updated.

## Update a lock

For `composer.lock`, run `composer update`. For `devkit.lock`, set the new exact versions in `devkit.php`, then:

```bash
rm devkit.lock
php bin/kcode init --lock
```

Without the file, `kcode init` resolves the graph again; with it, the graph stays the one it names.

## Alternatives

- **Exact versions in `devkit.php` only:** their dependencies still move, and the internal classes of
  php-code-coverage that `kcode coverage:evidence` reads are one of them.
- **No lock, and the versions in the record:** the record names the tools and cannot bring them back.
