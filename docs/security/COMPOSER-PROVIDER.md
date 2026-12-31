# Composer security provider

[Handbook](../README.md) · [Unified security scan](SECURITY-SCAN.md) · [CLI](../CLI.md#pinned-composer-audit)

`kcode security:sca --json` audits a Composer lock with a Composer executable you have approved, and prints the
result as canonical security evidence. It reports known advisories and abandoned packages as findings.
It audits the project lock (`composer.lock`) or the Devkit toolchain lock (`.kcode/composer.lock`). The
command exists since 1.4.0. It does not replace `kcode security`.

[`kcode security:scan`](SECURITY-SCAN.md) runs both audits together with the other providers.

## Requirements

- Linux, PHP 8.4 or newer, and a trusted project: Composer reads the project's `composer.json`.
- A stable Composer 2.x release, 2.8.0 or newer, installed as a regular file that only its owner can
  write. Give its canonical path (no symbolic link), its version and its SHA-256. Take the digest from a
  source you trust, such as the `composer.phar.sha256sum` file published with the release.
- A `php` launcher in the directory of the PHP binary that runs `kcode`. Composer's `#!/usr/bin/env php`
  line resolves it there.
- A dedicated Composer home: an existing directory without `config.json`, `auth.json` or
  `composer.json`. Composer keeps its cache in it.
- Network access to packagist.org, or to the repositories that publish advisories for the project.

Devkit does not download, install or update Composer.

## Usage

```bash
kcode --no-docker security:sca --json \
  --composer=/usr/local/bin/composer \
  --composer-version=2.11.3 \
  --composer-sha256=04f8b003da4e3a2459056591fbfebd02b4dc3e5adeb158616b90cf55a65113ec \
  --composer-home=/var/lib/kcode/composer-home \
  --revision="$(git rev-parse HEAD)" \
  --source-sha256="$(sha256sum composer.lock | cut -d' ' -f1)" \
  --state=clean
```

Every option above is required and is given once. `--revision`, `--source-sha256` and `--state` (`clean`
or `dirty`) describe the source the evidence is bound to. Devkit records them as given and does not
measure them. `kcode security:sca --help` lists the options.

### Project and toolchain scope

| `--scope` | Audited lock | Provider id in the evidence |
|---|---|---|
| `project` (default) | `composer.lock` | `composer-audit` |
| `toolchain` | `.kcode/composer.lock`, written by `kcode init` | `composer-audit-toolchain` |

The toolchain audit is the same Composer command with `--working-dir=.kcode`: there is no second
dependency engine. The two scopes are separate providers, so a finding always states which lock it
comes from, and neither audit answers for the other lock. The toolchain scope needs
`.kcode/composer.json` and `.kcode/composer.lock`; when either is missing the command exits 2, because
a missing lock is not a clean audit. The refusals below apply to the manifest of the audited scope.

| Exit | Meaning |
|---|---|
| 0 | The audit completed and reported no finding. |
| 1 | The audit completed and reported at least one advisory or abandoned package. |
| 2 | The audit is incomplete or was refused: tool not admitted, tool failure, no advisory access, unsupported report or invalid input. |

On exit 0 or 1, and on exit 2 after the tool was started or refused admission, standard output holds
the evidence JSON: the context, one report (`composer-audit` or `composer-audit-toolchain`) with its
status and findings, and the policy decision with its reasons. A refusal before the run prints no
evidence. Messages on standard error are fixed text. Composer's own output, advisory titles and links are never printed or stored.

Each finding names the package, the advisory identifier (`PKSA-…`) as its rule, the CVE when Composer
gives one, and the severity Composer reports. A severity that is missing or not one of `low`, `medium`,
`high`, `critical` is recorded as `unknown`. An abandoned package is a finding with the rule
`composer-abandoned` and severity `unknown`. The command blocks on every finding, whatever its severity.

## What the command refuses

These cases exit 2 before Composer runs, because each one can hide findings:

- `composer.json` sets `config.audit` or `config.policy` (ignored advisories, ignored severities,
  ignored abandoned packages, disabled policies).
- `composer.json` disables packagist.org. Real Composer 2.8.12 and 2.11.3 report a known-vulnerable lock
  as clean, with exit 0 and no warning, when no repository provides advisories.
- The Composer home holds global configuration or credentials.
- The Composer version is outside the supported range, or `kcode` runs through its container.

## How the report is read

Composer runs as `composer audit --locked --format=json --abandoned=fail --no-plugins --no-scripts
--no-interaction --no-ansi` in the project root, with `--working-dir=.kcode` for the toolchain scope.
For the standalone `security:sca` command the environment is exactly `PATH` (the directory of the PHP binary), `COMPOSER_HOME` and
`COMPOSER_ROOT_VERSION=1.0.0`. Nothing is inherited, so no credential,
proxy or `COMPOSER_*` override reaches it. `COMPOSER_ROOT_VERSION` stops Composer from calling git to
guess the root version; without it a library with no `version` field gets a warning on standard error.
The unified scan can additionally use an authenticated 1.1 owner configuration (since 1.13.0; see
[the unified scan guide](SECURITY-SCAN.md#owner-governed-composer-transport)). Configuration 1.1 refuses audited manifests that disable secure transport or TLS verification or override CA or proxy settings. The original 1.0 configuration and standalone SCA retain their original behavior; the independent configuration scan still detects insecure settings. Standalone SCA remains direct-only.

The report is accepted only when all of this holds:

- Standard error is empty, and the JSON has `advisories` and `abandoned`.
- `ignored-advisories`, `unreachable-repositories`, `filter` and `cooldown` are absent or empty, and
  there is no other section.
- Every package name, advisory identifier and CVE is well formed.
- The exit status is the one the declared Composer version gives for that report:

| Composer | Exit status |
|---|---|
| 2.8.0 – 2.8.3 | Number of packages with advisories plus abandoned packages, capped at 255 |
| 2.8.4 – 2.9.x | 1 for advisories, 2 for abandoned packages, 3 for both |
| 2.10.0 and newer | 1 for any finding |

A lock with no package makes Composer print `No packages - skipping audit.` with exit 0 and no report.
The command accepts exactly that as a complete audit with no finding. Anything else is an incomplete
audit, never a pass: a nonzero exit alone is not read as a vulnerability, and exit 0 alone is not read
as clean.

## Limitations

- The audit covers the packages in the audited lock. The command does not check that the lock matches
  its `composer.json`, or that `.kcode/vendor` holds what the toolchain lock states.
- Advisory coverage is what the project's repositories publish. A package from a repository without
  advisory data has no findings, and the command cannot tell.
- The abandonment state of an audited locked package is the metadata stored in its lock. A report
  with no abandoned packages is not a current maintenance assessment; see the separate review below.
- A match on a Composer 2.10+ filter list (for example the malware list) or cooldown list is reported as
  an incomplete audit (exit 2), not as a finding.
- Private repositories that need credentials are not supported: no credential is passed to Composer.
- A Composer warning fails the audit. This includes a newer PHP deprecating something an older Composer
  uses, and a future Composer release that adds a report section.
- The executable is checked just before it runs. The check does not authenticate its publisher and does
  not protect against a change between the check and the run. The process is not sandboxed.
- Composer 2.7 and older are not supported: they have no `audit --abandoned` option.
- With Composer 2.10 or newer, a lock without packages is an incomplete audit (exit 2) when the
  `composer.json` beside it states a requirement, for example a library that requires only `php`:
  Composer then ends with exit 1 and `No installed packages found`. Composer 2.8 and 2.9 report the
  same project as complete, and a project without any requirement is complete with every supported
  release. Observed with 2.9.0, 2.10.0 and 2.11.3 on 2026-12-09; the reference lock `empty` does not
  cover this case.

## Maintenance and abandonment review

The dependency audit measures known advisories and abandonment as Composer
reports them. The [dependency inventory](SUPPLY-CHAIN.md#dependency-inventory-kcode-sbom)
and [dependency review](SUPPLY-CHAIN.md#dependency-and-license-review-kcode-securitydependencies)
bind that evidence to both resolved locks, but neither verifies whether a
repository is still maintained. An absence of advisories, an empty
`abandoned` report, a recent release or a suggested replacement is not
evidence that a component remains supported.

Review maintenance separately for both the runtime/development resolution
and the toolchain resolution, including transitive dependencies. For a
release candidate, retain the exact locked package name, version and
source reference, the inventory digest, date of the observation, and
findings from the repositories' current published maintenance metadata.
Composer's read-only maintenance inventory complements the governed
audit, for example from the project root after `kcode init`:

```bash
composer --no-plugins --no-scripts --no-interaction outdated --locked --format=json
composer --no-plugins --no-scripts --no-interaction outdated --locked --format=json --working-dir=.kcode
```

Use the current registered package record, official release/support
information and upstream repository to corroborate maintenance state,
provenance, abandonment or deprecation. A missing, stale or unreachable
maintenance source is an unresolved observation, not a supported verdict.
Record whether a newer version addresses a security defect, ends support,
changes maintenance ownership or simply adds functionality; being outdated
does not establish a vulnerability or abandonment.

The owner disposes of each confirmed maintenance concern within the
component's documented risk-based update/remediation time frames. If a
replacement changes behaviour, preserve the existing contracts, score
semantics and applicable gates with differential evidence before
adoption; do not assume that an upstream recommendation implements the
same rule. Where a replacement is not yet admissible, record the risk,
mitigation, responsible owner and an explicit review/expiry instead of
quietly treating an abandoned dependency as maintained. Do not suppress
an audit finding, disable a provider, change a lock to obtain a green
report, or transfer an approval to a different dependency. This review
supports ASVS 5.0 V15.1.2 and V15.2.1; it does not independently certify
application conformance or substitute for `kcode security:scan`,
`kcode security:dependencies` or the release gate.

### Reproduced locked versus live metadata (issue #115)

On 2026-12-27, PHP 8.4.29 and the official Composer 2.11.4 PHAR
(SHA-256 `564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de`)
reproduced the reported discrepancy in a disposable copy of the historical
Serializer 4.0.0 engineering lock (SHA-256
`6864839e58dc4100bc8e7e9364cc06bbc9ec8084cb4f122c29950b420352fb0e`).
The locked package `tomasvotruba/cognitive-complexity` 1.2.0 pinned
`b95cac90113161b6063919bcb5aa3a51ce2aedcf` and its record lacked the
`abandoned` field. The official Packagist package record observed on
that date marked both 1.2.0 and 1.3.0 abandoned, recommending
`symplify/phpstan-rules`.

The comparison used the same Composer executable, lock, origin access
and `COMPOSER_ROOT_VERSION=1.0.0`. The audit command used the exact
arguments of the adapter above; the ordinary network-capable diagnostic
is not an isolated G6 result.

| Observation | Exit | Result |
| --- | ---: | --- |
| `composer audit --locked --format=json --abandoned=fail`, original lock | 0 | 0 advisories; `abandoned: []` |
| `composer outdated --locked --format=json`, original lock | 0 | Latest 1.3.0; abandonment and recommended replacement reported |
| `composer audit --locked --format=json --abandoned=fail`, positive control | 1 | 0 advisories; the one abandoned package reported |

For the positive control only, a separate disposable lock copy gained
`"abandoned": "symplify/phpstan-rules"` on the exact package record. Removing
that single field made the decoded copy identical to the original.
No package version, source reference or dependency relation changed. The
original lock SHA-256 was unchanged before and after the observation.
All three commands completed with empty standard error.

The difference is in Composer's data source: its 2.11.4
[AuditCommand](https://github.com/composer/composer/blob/2.11.4/src/Composer/Command/AuditCommand.php)
passes locked package objects to
[Auditor](https://github.com/composer/composer/blob/2.11.4/src/Composer/Advisory/Auditor.php),
which checks abandonment on those objects.
[ShowCommand](https://github.com/composer/composer/blob/2.11.4/src/Composer/Command/ShowCommand.php),
used by `outdated`, checks abandonment on the latest package metadata.
The advisory lookup is still performed by the audit. The discrepancy is
therefore not a vulnerability finding and does not justify changing an
admission result, relaxing the provider or editing an admitted lock.
The maintained independent cognitive reference is governed by
[ADR-040](../adr/ADR-040-first-party-cognitive-complexity.md); consumers
must follow the documented migration and admission controls.

References: [official Packagist metadata](https://packagist.org/packages/tomasvotruba/cognitive-complexity.json),
[Composer `outdated`](https://getcomposer.org/doc/03-cli.md#outdated),
[OWASP ASVS 5.0 V15](https://github.com/OWASP/ASVS/blob/v5.0.0/5.0/en/0x24-V15-Secure-Coding-and-Architecture.md),
[issue #115](https://github.com/KaririCode-PHP/devkit/issues/115).

## Validation

```bash
php tests/security-composer.php                                   # adapter and pinned process, stand-in tool
php bin/kcode test --filter='ComposerAuditAdapterTest|SecurityScaCommandTest'
php tests/security-composer-real.php /path/to/composer            # real Composer, network
php tests/security-composer-real.php /path/to/composer build/kcode.phar
```

The real-tool test copies the [reference locks](../../tests/Fixtures/composer-audit/README.md) into
temporary projects and runs the command against them. For the project scope it checks a clean lock,
advisories with and without a CVE, an abandoned package, both together, a lock without packages, a
library without a version, an unreachable advisory source, a malformed lock, a project that disables
packagist.org and a wrong executable digest. For the toolchain scope it checks a vulnerable toolchain
lock next to a clean project lock and the reverse, a toolchain lock without packages, a missing
toolchain lock, a toolchain manifest with an audit policy and an unreachable advisory source.

Results on 2026-12-08, PHP 8.4.21 on Linux x86-64, executables verified against the digests published
on getcomposer.org:

| Composer | Real-tool test |
|---|---|
| 2.8.0, 2.8.3, 2.8.4, 2.8.12 | 22 of 22 checks pass |
| 2.9.0, 2.9.8 | 22 of 22 checks pass |
| 2.10.0, 2.10.3 | 22 of 22 checks pass |
| 2.11.0, 2.11.3 | 22 of 22 checks pass |
| 2.7.9 | Refused as unsupported |

The same test passes through `build/kcode.phar` (Composer 2.11.3) and inside the `php:8.4-cli` image as
root (PHP 8.4.27, Composer 2.8.12 and 2.11.3). On the same date, all 8,114 advisories published by
packagist.org matched the package-name, identifier, CVE and severity formats the adapter requires.
CI runs the real-tool test with the runner's Composer in the quality job, and again through the PHAR in
the PHAR job.

References: [Composer `audit`](https://getcomposer.org/doc/03-cli.md#audit),
[Composer 2.8.4](https://getcomposer.org/changelog/2.8.4),
[Composer 2.10.0](https://getcomposer.org/changelog/2.10.0).
