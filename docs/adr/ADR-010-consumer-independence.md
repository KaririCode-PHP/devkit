# ADR-010: Framework-independent adoption and quality profiles

**Status:** Accepted
**Date:** 2026-12-08

## Context

KaririCode Devkit is distributed on its own, through Composer and as a PHAR. Its documentation commands (`docs:*`, unreleased), which cover inventory, export, integrity, federation and portal projection, accept any valid Composer package identity. Provisioning and analysis defaults do not follow the same rule in release 1.3.1: the `kariricode/` vendor prefix of the package name is one of the conditions for on-demand provisioning, and every project receives the analysis defaults written for KaririCode components. The quality policy of a project belongs to its owner and must not depend on the ecosystem that the package name suggests.

## Decision

Project detection resolves two settings that do not depend on the vendor. Both are unreleased.

`auto_provision` is the adoption policy. An explicit boolean in `devkit.php` wins. Without it, a project is adopted when it has a `devkit.php`, a `devkit.lock` or an existing `.kcode/` directory. The earlier behavior of the `kariricode/` prefix, which also adopts a project, and the `kaririCodeComponent` field of the `ProjectContext` constructor stay as a compatibility bridge until a breaking release that is reviewed separately. `KCODE_NO_PROVISION` turns on-demand provisioning off whatever the policy says. It does not stop container mode (`--docker`) from generating `.kcode/` when the container files are missing, or from starting the container. Having a `composer.json` is not enough: a project that was never adopted is not provisioned.

`quality_profile` selects the default rules, independently of adoption. The `generic` profile applies PSR-12, excludes no source directory and uses the Rector `CODE_QUALITY` set without a forced PHP 8.4 migration. The optional `kariricode` profile keeps the historical defaults. An explicit value selects either profile for a package of any vendor, KaririCode projects included; without one, a `kariricode/` package gets `kariricode` and any other package gets `generic`. Root configs and the existing overrides remain supported. A project outside the `kariricode/` vendor that relied on the earlier defaults selects the `kariricode` profile to keep its gates. The PHP version, tooling, test bootstraps and extensions that a framework needs remain the consumer's concern.

Discovery, source authorization, portal branding, hosting and publication stay outside the reusable Devkit core. The reference consumer in `examples/engineering-portal/` is an example only. A downstream portal pins a reviewed Devkit release; Devkit never depends on the portal.

## Consequences

- A project of any vendor can opt into the same provisioning without renaming its package.
- Under the `generic` profile, analysis no longer excludes the interfaces under `src/Contract` without saying so.
- A project outside the `kariricode/` vendor that already uses Devkit gets the `generic` defaults when it moves to a version with this decision: its excluded directories, code-style rules and Rector sets change unless it selects the `kariricode` profile.
- `kariricode/` projects are not migrated silently: they keep automatic provisioning and the `kariricode` profile. Moving them to an explicit policy and removing the prefix bridge both need a separate review.
- A shared toolchain is not a sandbox and does not guarantee compatibility with a framework. The consumer's own gates and review remain necessary.
- A downstream portal that needs the unreleased commands pins a reviewed revision of Devkit until a release contains them.

## References

- [ADR-008](ADR-008-on-demand-provisioning.md): the on-demand provisioning that this decision opens to any vendor.
- [ADR-009](ADR-009-root-config-precedence.md): the root configs that remain supported.
- [Configuration guide](../CONFIGURATION.md): the `auto_provision` and `quality_profile` settings, their defaults and the rules of each profile.
- [Adoption guide](../ADOPTION.md): how a new or existing project adopts Devkit.
