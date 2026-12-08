# ADR-010: Framework-independent adoption and quality profiles

**Status:** Proposed (implementation under review)
**Date:** 2026-12-08

## Context

DevKit is distributed independently through Composer and PHAR. Its framework-independent documentation inventory, export, integrity, federation and portal projection already accept arbitrary valid Composer package identities. A vendor prefix currently influences provisioning and historical analysis defaults. A user-owned quality policy must not be a prerequisite for belonging to a particular ecosystem.

## Decision

Resolve a vendor-neutral autoProvision policy at project detection. Explicit auto_provision wins; otherwise devkit.php, devkit.lock, or an existing .kcode marks adoption. Keep the old prefix behavior and ProjectContext constructor field as a compatibility bridge until a separately reviewed breaking release. KCODE_NO_PROVISION overrides any automatic preparation. Never provision a previously unadopted unrelated project merely because it has composer.json.

Resolve quality_profile independently. Generic defaults are PSR-12, no source exclusions and Rector CODE_QUALITY without a forced PHP 8.4 migration. The optional kariricode profile preserves historical defaults. Explicit configuration selects either for any Composer vendor, including KaririCode projects. Root configs and existing overrides remain supported. Generic existing consumers may opt into the previous policy to preserve their gates. The framework-specific PHP version, tooling, test bootstraps and extensions remain consumer concerns.

Keep discovery, source authorization, portal branding, hosting and publication outside the reusable DevKit core. The reference consumer is only an example. A downstream portal must pin a reviewed DevKit release, never require DevKit to depend on the portal.

## Consequences

- New independent projects can opt into identical provisioning without renaming packages.
- Generic analysis no longer silently excludes interfaces under src/Contract.
- Historical projects are not silently migrated. Explicit policy and future removal of the prefix compatibility bridge require separate review.
- A shared toolchain is not a sandbox or guarantee of framework compatibility; real consumer gates and review remain necessary.
- The standalone portal continues to consume its pinned preview revision until an approved DevKit release exists.
