# P2 — Supply-chain assurance

This guide covers the dependency inventory (`kcode sbom`, P2.1) and the dependency and license review
(`kcode security:dependencies`, P2.2). Both are unreleased. Release integrity and provenance (P2.3)
and the release gate (P2.4) are not implemented yet; [Release artifacts](#release-artifacts) says what
exists for releases today.

The inventory repeats what the Composer locks say, and the review repeats what the inventory and a
dependency audit say. Neither proves that a dependency is safe or that a license is acceptable.

## Dependency inventory (`kcode sbom`)

```bash
COMPOSER_ROOT_VERSION=1.4.0 kcode sbom sbom.cdx.json
```

Writes a CycloneDX 1.5 JSON document from `composer.json`, `composer.lock` and, when they exist, the
toolchain manifest and lock in `.kcode/`. Nothing is installed, downloaded or executed, and `vendor/`
is not read: the inventory is what the locks resolve, not what is on disk. The output defaults to
`sbom.cdx.json`; the version of the project comes from `COMPOSER_ROOT_VERSION` (a leading `v` is
dropped) and defaults to `dev-main`.

| Content | How the document states it |
|---|---|
| Package identity | `group`, `name` and `version` as the lock spells them. `purl` and `bom-ref` are `pkg:composer/<vendor>/<name>@<version>`, with the name in lowercase and the version percent-encoded |
| Exact source | Properties `cdx:composer:package:sourceReference` and `cdx:composer:package:distReference`: the commit, which a branch version such as `dev-main` does not name. The dist SHA-1 is a hash when the lock holds one |
| Scope | One property `kariricode:devkit:scope` for each scope the package is found in: `runtime` (`packages`), `development` (`packages-dev`), `toolchain` (`.kcode/composer.lock`). The CycloneDX `scope` is `required` for a runtime package and `excluded` for any other; a development package that is not a runtime package also carries `cdx:composer:package:isDevRequirement` |
| Dependency graph | `dependencies` has one entry for the project and one for each component, with the requirements its lock resolves. A name another package replaces or provides leads to that package. Platform requirements (`php`, `ext-*`, `lib-*`, `composer-*`) are not components |
| Unresolved requirement | A requirement no locked package satisfies is a property `kariricode:devkit:unresolvedRequirement` of the component that requires it, and that component is listed in `compositions` as `incomplete` |
| Toolchain coverage | Metadata property `kariricode:devkit:toolchain`: `inventoried` (lock and manifest read), `inventoried-without-manifest` (the tools the project asks for are not known) or `not-inventoried` (no toolchain lock). Unless it is `inventoried`, the project itself is listed as `incomplete` |
| Licenses | A declared license that is an SPDX identifier of the CycloneDX 1.5 list is an `id`, in the spelling of that list. Any other declared text is a `name`. A package that declares none has no `licenses` entry |

The project lock and the toolchain lock are two resolutions. A package both hold at the same version is
one component with two scopes; at different versions it is two components. A requirement is linked
inside its own lock only.

The command prints one line, for example:

```text
sbom.cdx.json: fixture/shop 2.0.0, 10 component(s) (6 runtime, 2 development, 3 toolchain), 12 dependency edge(s), 1 unresolved requirement(s)
```

A component found in two scopes is counted in both, so the scope counts can add up to more than the
number of components. A locked package without a usable name or version stops the command: no document
is written.

### Limits of the inventory

- Only Composer locks are read. PHP itself, extensions, system libraries, Node packages and the content
  of container images are not inventoried.
- Without `composer.lock` there is no inventory. Without `.kcode/composer.lock` the toolchain is not
  inventoried, and the document says so.
- An edge says that a requirement is resolved, not which version constraint it carries. The
  `require-dev` sections of dependencies are not in a lock and are not listed.
- A license is what the package declares in its own `composer.json`, as the lock records it. No license
  file is read and nothing is checked against the package content.
- A license expression such as `(MIT or Apache-2.0)` is not parsed; it is kept as text. So is an SPDX
  identifier that is newer than the list in the CycloneDX 1.5 schema.
- The SHA-1 of a dist archive is the only package hash Composer records. Packages installed from
  source have none.
- The document is not signed and carries no vulnerability data.

## Dependency and license review (`kcode security:dependencies`)

```bash
kcode security:dependencies --sbom=sbom.cdx.json [--evidence=evidence.json] [--json=review.json]
```

Reads an SBOM written by `kcode sbom` and, optionally, the evidence JSON of
[`kcode security:scan`](SECURITY-SCAN.md) or [`kcode security:sca`](COMPOSER-PROVIDER.md) for the same
locks. It prints the packages by scope with the license state of each and the dependency-audit
findings recorded for it, and can write the same review as JSON
([schema](../schema/dependency-review-1.0.schema.json)). It runs no tool, needs no project directory
and no network access.

A package has one of three license states:

| State | Meaning |
|---|---|
| `identified` | Every license the package declares is an SPDX identifier |
| `unidentified` | It declares something else, for example `proprietary` or a license expression |
| `missing` | It declares no license |

Only `identified` is counted as known. The review never treats an unidentified or missing license as
acceptable, and it does not decide whether an identified license is acceptable either.

Findings come from the two dependency audits: `composer-audit` speaks for the project lock (runtime and
development scopes) and `composer-audit-toolchain` for the toolchain lock. A finding is attributed to
the package of that name in the lock its audit covers. Each scope shows the state of its audit:

| Audit column | Meaning |
|---|---|
| `complete` | The audit ran; the number of packages with findings is a result, including `0` |
| `not assessed` | No evidence was given, or the evidence holds no report of that audit. No finding is known, and the count is `-` |
| any other status | The audit did not complete (`error`, `timeout`, `unavailable`, ...). Its findings are not used, and the count is `-` |

Example, for the reference project of `tests/Fixtures/sbom` without evidence:

```text
Dependency and license review of fixture/shop 2.0.0
Inventory: 10 package(s), toolchain inventoried; SBOM SHA-256 <sha256>.
Findings: no evidence was given, so no finding is known. That is not a clean result.

  SCOPE        PACKAGES SPDX LICENSE OTHER LICENSE NO LICENSE WITH FINDINGS  DEPENDENCY AUDIT
  runtime             6            4             1          1             -  not assessed
  development         2            2             0          0             -  not assessed
  toolchain           3            3             0          0             -  not assessed

Declared SPDX licenses: MIT 6, Apache-2.0 1, BSD-3-Clause 1, GPL-3.0-or-later 1

License not identified: 2 package(s)
  runtime                  fixture/branch dev-feature/login: no license declared
  runtime                  fixture/closed 3.0.0: declares "proprietary", not an SPDX identifier

Unresolved requirements: 1
  fixture/logger 1.0.0 requires fixture/missing, which no locked package satisfies

This review repeats declared metadata. It is not a statement of license compliance: 2 package(s) have no identified license.
```

With evidence, a section `Packages with findings` lists each package with the advisory identifiers,
severities and CVE identifiers the audit recorded. Advisory titles and tool messages are not in the
evidence and so are not in the review.

Exit codes:

| Code | Meaning |
|---|---|
| 0 | The review was produced. This says nothing about the findings or the licenses in it |
| 2 | The arguments, the SBOM or the evidence were not admitted, the report file could not be written, or the evidence holds findings for packages the SBOM does not list in that scope |

Whether findings block is decided by `kcode security:scan` under the owner policy, not by this command.

### Limits of the review

- Only the SBOM format of `kcode sbom` of this DevKit release is read. A CycloneDX document of another
  generator, or of an earlier DevKit release, does not state the scopes and is refused.
- The evidence is read, not verified: its digest, policy and run identity are not checked here. The
  review prints the SHA-256 and the revision of the evidence it read so the two can be tied together
  where the evidence is verified.
- The evidence names packages, not versions. Evidence of other locks is detected only when it holds a
  finding for a package the SBOM does not list in that scope. Produce the SBOM and the evidence from
  the same revision.
- The development and runtime scopes share one lock and one audit; a package found in two scopes is
  counted in both.
- There is no license policy, no compatibility analysis and no legal conclusion. Text that is not
  short printable ASCII is not repeated: such a license is shown as `(license text not shown)`.
- A summary section lists at most 100 packages and says how many it left out; the JSON report lists
  all of them. An SBOM is limited to 16 MiB and 20 000 components, an evidence file to 8 MiB.

## Validation

- `tests/Fixtures/sbom` is the reference project: three scopes, a package in two scopes, one name at
  two versions in two locks, `replace` and `provide`, a branch version, an unresolved requirement and
  identified, unidentified and missing licenses.
- PHPUnit: `QualityScriptCommandTest` (generator), `DependencyInventoryTest`, `DependencyReviewTest`
  and `SecurityDependenciesCommandTest`.
- `tests/supply-chain-real.php` runs 13 checks through the source launcher or the PHAR: the reference
  project, a project whose locks hold packages with known advisories audited by a real Composer, and
  this repository itself. With `--spdx` a fourteenth check compares the license identifiers the
  generator knows with the 613 of the schema.
- CI (`PHAR Build Smoke Test` job) runs that script for both launchers and validates every SBOM against
  the official CycloneDX 1.5 schema and every review against its schema. The three schema files come
  from revision `c320fc0f0b46873864927d9d5684eea7ba439728` of `CycloneDX/specification` and are checked
  by SHA-256 before use.

Run the regression locally after `composer install` and `kcode init`:

```bash
php tests/supply-chain-real.php --composer="$(realpath "$(command -v composer)")"
```

Validated on 2026-12-08 with PHP 8.4.21 on Linux, Composer 2.8.12 and 2.11.3, and `jsonschema` 4.25.1,
through the source launcher and the PHAR; the regression also passed with Composer 2.11.3 on PHP 8.4.27
with Xdebug 3.5.3 and OPcache loaded, in an image built from `php:8.4-cli`. The CI runs of the accepted
revision are in the [roadmap status](SECURITY-ROADMAP.md#status).

## Release artifacts

Today a release carries the PHAR and its SHA-256 checksum. The [release workflow](../../.github/workflows/release.yml)
publishes only after CI and Code Quality succeeded for the exact main revision, and the publishing job
compares the PHAR and release-note digests the candidate job produced
([SPEC-012](../spec/SPEC-012-ci-security-hardening.md)). That is integrity inside one workflow: the
checksum verifies bytes against a digest the reader already trusts, not who built them. There is no
signature, attestation or provenance yet, and no SLSA level is claimed. See
[Releases](../RELEASES.md) for consumer verification.

The executables the security commands run are admitted by a caller-supplied SHA-256
([SPEC-007](../spec/SPEC-007-provider-admission.md)); that does not verify a publisher either.

P2.3 and P2.4 of the [roadmap](SECURITY-ROADMAP.md) are to add standard provenance verification and a
release gate. Reproducible-build comparison, VEX and workflow scanning are conditional (P2.C1) and are
not planned without a recorded need and maintainer approval.
