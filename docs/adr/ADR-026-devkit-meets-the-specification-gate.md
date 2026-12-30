# ADR-026: The devkit meets the gate of the specification it checks

**Status:** Accepted — amended by [ADR-047](ADR-047-scripts-meet-the-gate.md): Psalm checks the scripts and the launcher at `errorLevel` 1 as well
**Date:** 2026-12-11

## Context

`kcode spec:check` (1.6.0) checks a project against KaririCode Specification 4.5.0, and on the devkit itself
it failed: `composer.json` declared no ARFA or ASVS level (§4), and the devkit ran its generated
configurations, PHPStan level 9 and Psalm level 3, where §29.1 asks for the configuration committed at the
root with PHPStan `level: max`, Psalm `errorLevel="1"`, both without a baseline, PHP-CS-Fixer with
`@PER-CS3x0` and PHPUnit with `failOnRisky`, `failOnWarning`, `failOnNotice` and `failOnDeprecation`.

The security gate of §24 was not met either. `SECURITY.md` had no threat model, no ASVS map and no
supply-chain section (§24.5). No PHPUnit test was grouped as the fail-closed suite (§24.2). CI ran
`kcode security:scan` with the six providers on the labeled corpus of `tests/Fixtures`, not on the devkit,
and the scan of the release candidate ran the two dependency audits only, under a policy that blocked from
severity `high`, where §24.3 asks for `medium` or stricter.

At PHPStan `max` and Psalm `errorLevel="1"`, almost every finding in `src/` came from values decoded from
JSON, from `devkit.php` and from tool reports, read as `mixed` and used as typed.
The audit of that work found one defect: the generated Psalm and PHPUnit XML, the generated PHP-CS-Fixer
and Rector PHP, and the generated PHPStan NEON wrote a directory or a suite name without encoding it, so a
name from `composer.json` could change the structure of the file.

## Decision

- **The configurations committed at the root.** `phpstan.neon.dist`, `psalm.xml.dist`, `phpunit.xml.dist`
  and `.php-cs-fixer.dist.php` hold the gate of §29.1, and `devkit.php` sets `root_configs`, so
  `kcode analyse`, `kcode test` and `kcode cs:fix` run them. The `.dist` names are used because
  `.gitignore` keeps a developer's own `phpstan.neon` and `.php-cs-fixer.php` out of the repository. The
  PHPStan and PHP-CS-Fixer configurations cover the bundled scripts and the launcher with `src/`.
- **Every decoded value is typed where it is read.** `Decoded` narrows a decoded value to the type the
  caller needs, or to null, and `DevkitConfig` reads each setting through a reader of its type, which
  refuses a setting of another type. Nothing is cast, suppressed or put in a baseline to reach the
  levels.
- **Psalm `errorLevel` 3 for the scripts and the launcher.** They include files whose path is known at run
  time only (`require $autoloader`), which Psalm reports at `errorLevel` 1 as `UnresolvableInclude`.
  Nothing but a suppression would hide it, so CI checks them with the generated configuration at level 3,
  as before. PHPStan checks them at `max`.
- **Generated configurations encode what they write.** A name is written as XML text with
  `htmlspecialchars(…, ENT_XML1 | ENT_QUOTES)`, as a PHP string with `var_export`, and as a NEON string
  quoted with `json_encode` unless it is a plain path.
- **ARFA level 1, ASVS level 1.** `extra.kariricode` declares ARFA 1.3 at level 1, ASVS level 1 and
  specification 4.5.0. ARFA levels 2 and 3 describe reactive, event-driven components; `kcode` is a
  synchronous command-line tool, so level 1 is what it is, not a shortfall. ASVS level 1 is the highest
  level whose every requirement `SECURITY.md` maps to a test or shows not to apply: §22 claims no
  requirement without its test.
- **The security gate on the devkit.** The release candidate of CI is scanned by
  `tests/security-self-scan.php` with the six providers required and a policy that blocks from severity
  `low`, stricter than §24.3 asks, and CI fails unless the result is `passed`. The tests that inject a
  fault into a security path and expect a denial carry the PHPUnit group `fail-closed`, which CI runs as
  its own step. CI also runs `kcode spec:check` and checks that the PHAR holds no `.git` or `.github` path
  (ASVS 13.4.1).
- **SHA-256 for every fingerprint.** The fingerprints of the toolchain state and the tag of the generated
  image used SHA-1. No decision of trust rested on them, but every other digest of `kcode` is SHA-256 and
  ASVS 11.4.1 admits approved hash functions only, so they use SHA-256. This replaces the
  `sha1(Dockerfile)` of the image tag that [ADR-007](ADR-007-container-runtime.md) describes.

## Consequences

- `kcode spec:check` passes on the devkit, and CI fails when it does not.
- `DevkitConfig::get()` is replaced by typed readers. A project whose `devkit.php` gives a setting of
  another type, such as a string where a list is expected, gets a configuration error instead of a value
  that failed later or was ignored.
- A project upgraded to the version that holds this change regenerates its configurations, reinstalls its
  toolchain from its lock and builds its image once, because the fingerprints changed.
- The configurations `kcode init` generates for a project are unchanged: the `kariricode` profile still
  generates PHPStan level 9 and Psalm level 3. A project meets §29.1 with its own root configuration, as
  the devkit now does.
- The release candidate is held back by a finding of any of the six providers, not only by an advisory.
  The configuration and the policy of that scan come from the workflow, which a pull request can change:
  review guards them, not a digest kept apart from the change (see [CI](../CI.md#workflows-of-this-repository)).
- ASVS level 2 would add requirements this repository does not yet map to tests, such as an inventory of
  the security events `kcode` records and of its cryptographic material. Moving to it is a separate change.

## References

- [ADR-009](ADR-009-root-config-precedence.md): the configuration committed at the root, and `root_configs`.
- [ADR-021](ADR-021-devkit-gates-itself.md): the gates the devkit runs on itself.
- [ADR-024](ADR-024-specification-manifest.md): `kcode spec:check` and the bundled manifest.
- [Security policy](../../SECURITY.md): the threat model, the ASVS map and the supply chain.
- KaririCode Specification 4.5.0 §4, §22, §24 and §29.1; OWASP ASVS 5.0.0.
