# Supply-chain assurance

[Handbook](../README.md) · [Unified security scan](SECURITY-SCAN.md) · [Releases](../RELEASES.md)

This guide covers the dependency inventory (`kcode sbom`), the dependency and license review
(`kcode security:dependencies`) and the release admission (`kcode security:release`). The two review
commands, and the scopes, the dependency graph and the unresolved requirements of `kcode sbom`
described below, exist since 1.4.0.
[Release artifacts](#release-artifacts) says what a Devkit release carries and how to verify it.

The inventory repeats what the Composer locks say, and the review repeats what the inventory and a
dependency audit say. Neither proves that a dependency is safe or that a license is acceptable. The
release admission verifies that an artifact is the attested build of an expected source revision and
that its evidence is complete. It is not proof of security either.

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
The inventory and dependency-audit reports do not independently establish
whether a repository is still maintained. Review the live maintenance and
abandonment metadata separately; see [the maintenance review and controlled
locked-metadata reproduction](COMPOSER-PROVIDER.md#maintenance-and-abandonment-review).


### Limits of the review

- Only the SBOM format of `kcode sbom` of this Devkit release is read. A CycloneDX document of another
  generator, or of an earlier Devkit release, does not state the scopes and is refused.
- The evidence is read, not verified: its digest, policy and run identity are not checked here. The
  review prints the SHA-256 and the revision of the evidence it read so the two can be tied together
  where the evidence is verified.
- The evidence names packages, not versions. Evidence of other locks is detected only when it holds a
  finding for a package the SBOM does not list in that scope. Produce the SBOM and the evidence from
  the same revision.
- A lock resolves one version of a package. An SBOM that lists one name at two versions in the same
  lock, the project lock of the runtime and development scopes or the toolchain lock, is refused here
  and by `kcode security:release` (since 1.5.0): the findings of its audit could not be told apart
  between the two. One name at one version in each lock is read.
- The development and runtime scopes share one lock and one audit; a package found in two scopes is
  counted in both.
- There is no license policy, no compatibility analysis and no legal conclusion. Text that is not
  short printable ASCII is not repeated: such a license is shown as `(license text not shown)`.
- A summary section lists at most 100 packages and says how many it left out; the JSON report lists
  all of them. An SBOM is limited to 16 MiB and 20 000 components, an evidence file to 8 MiB.

## Release admission (`kcode security:release`)

```bash
kcode security:release \
  --artifact=kcode.phar --checksum=kcode.phar.sha256 --provenance=kcode.phar.sigstore.json \
  --gh=/opt/gh/bin/gh --gh-sha256=<sha256> \
  --repository=KaririCode-PHP/devkit --revision="$(git rev-parse HEAD)" --ref=refs/heads/main \
  --workflow=.github/workflows/ci.yml \
  --sbom=sbom.cdx.json --evidence=evidence.json --evidence-sha256=<sha256> \
  --config=/etc/kcode/security.json --config-sha256=<sha256> \
  --policy=/etc/kcode/policy.json --policy-sha256=<sha256> \
  [--json=admission.json]
```

Decides whether a built artifact may be released as the build of an expected source revision. It puts
together the checksum of the build, a GitHub artifact attestation of the artifact, the evidence of
[`kcode security:scan`](SECURITY-SCAN.md) and the SBOM of `kcode sbom`, and gives one result. It
publishes nothing, signs nothing and uses no GitHub token. Every option except `--json` is required and
is given once.

### Controls

| Control | Passes when | Reasons when it does not |
|---|---|---|
| `artifact-integrity` | The SHA-256 of the artifact is the one the checksum file (`sha256sum` output) records in its only entry for that file name | `failed`: `sha256-mismatch`. `incomplete`: `artifact-unreadable`, `checksum-not-admitted` |
| `provenance` | The attestation verifies against the Sigstore trust roots for these bytes and this repository, and its signing certificate names the expected revision, ref and workflow, on a GitHub-hosted runner | `failed`: `not-verified`, `revision-mismatch`, `ref-mismatch`, `workflow-mismatch`, `predicate-mismatch`, `subject-mismatch`, `issuer-mismatch`, `repository-mismatch`, `runner-mismatch`. `incomplete`: `bundle-missing`, `trust-roots-unavailable`, `tool-not-admitted`, `tool-timeout`, `tool-error`, `unsupported-output`, `unsupported-platform`, `artifact-unreadable` |
| `security-scan` | The evidence is the file `--evidence-sha256` names, was produced for `--revision` on a clean checkout, verifies under the owner configuration and policy, holds no finding that blocks, and holds a completed `composer-audit` report, and a completed `composer-audit-toolchain` report unless the SBOM says that no toolchain lock was inventoried. Official KaririCode repositories must also meet the security floor below | `failed`: `blocking-findings`. `incomplete`: `evidence-missing`, `owner-documents-not-admitted`, `evidence-digest-mismatch`, `evidence-revision-mismatch`, `evidence-uncommitted-changes`, `evidence-not-verified`, `scan-incomplete`, `audit-not-performed`, `security-floor-incomplete` |
| `dependency-inventory` | The SBOM is admitted, holds no unresolved requirement, and every finding of the evidence belongs to a package it lists | `incomplete`: `sbom-not-admitted`, `unresolved-requirements`, `evidence-mismatch` |
| `license-review` | Never judged. It is `reported`, with `all-identified` or `not-all-identified` | `incomplete`: `sbom-not-admitted` |

For an official `KaririCode-PHP/*` repository, whose identity must verify in the artifact attestation
(case-insensitive GitHub owner name), the configured required providers must cover both dependency
audits, Psalm taint, Gitleaks, a code rule engine, and a configuration rule engine (Specification
§24.2–§24.3). The toolchain inventory must include its manifest and lock, and the blocking threshold
must be medium or stricter. A missing requirement yields `security-floor-incomplete`.
The general-purpose artifact admission of other repositories remains governed by their owner policy.
This security-scan control does not replace the separate fail-closed suite, secret-scan self-test,
threat model, ASVS evidence or the other release gates.

A control is `failed` when what was verified contradicts the release: the bytes differ, the attestation
does not verify or names another source, or findings block. It is `incomplete` when it could not be
evaluated: an input is missing, unreadable or not about this candidate, or a tool was not available.
Evidence produced for another revision is incomplete, because it says nothing about this candidate. An
attestation that names another revision is a failure, because it says the artifact was built from
something else.

| Result | Exit code | Meaning |
|---|---|---|
| `admitted` | 0 | Every control passed, and the licenses were reported |
| `rejected` | 1 | Every control was evaluated and at least one failed |
| `incomplete` | 2 | At least one control could not be evaluated, or the arguments are invalid. An incomplete control decides the result even when another control failed |

Example, for the public attestation the regression uses (digests shortened):

```text
Release admission of gh_2.106.1_linux_amd64.tar.gz
Artifact: SHA-256 <sha256>, 15191210 bytes.
Expected: cli/cli at revision 9171e63e7e6028db976bd064d9f65ce62c93d2ff on refs/heads/trunk, built by .github/workflows/deployment.yml.
Attested: revision 9171e63e7e6028db976bd064d9f65ce62c93d2ff on refs/heads/trunk, signed by https://github.com/cli/cli/.github/workflows/deployment.yml@refs/heads/trunk, run https://github.com/cli/cli/actions/runs/47232517994/attempts/1.
Evidence: SHA-256 <sha256>, 0 finding(s), 0 blocking.
Inventory: kcode-fixture/clean dev-main, 1 package(s), toolchain inventoried; SBOM SHA-256 <sha256>.

  CONTROL                RESULT       REASON
  artifact-integrity     passed       sha256-match
  provenance             passed       verified
  security-scan          passed       no-blocking-findings
  dependency-inventory   passed       complete
  license-review         reported     all-identified

  SCOPE        PACKAGES SPDX LICENSE OTHER LICENSE NO LICENSE WITH FINDINGS  DEPENDENCY AUDIT
  runtime             1            1             0          0             0  complete
  development         0            0             0          0             0  complete
  toolchain           1            1             0          0             0  complete

Result: admitted. Every control passed for this artifact and the expected source.

An admission says the artifact is the attested build of the expected source and that its evidence is
complete under the owner policy. It is not proof of security, the license review is not a statement
of compliance, and no SLSA level is claimed.
```

For each control that did not pass, a section `What to do` gives one fixed sentence. The same artifact
with one byte appended:

```text
  CONTROL                RESULT       REASON
  artifact-integrity     failed       sha256-mismatch
  provenance             failed       not-verified
  ...

Result: rejected. Every control was evaluated and at least one failed. Do not publish this artifact.

What to do:
  artifact-integrity: The artifact is not the file the checksum was written for. Do not publish it: take the artifact and its checksum from the same build, or build again.
  provenance: The attestation does not verify for this artifact and repository: the artifact was changed after it was attested, the bundle belongs to another artifact or repository, it was signed on a self-hosted runner, or it is not a valid Sigstore bundle. Do not publish the artifact; build and attest it again in the release workflow.
```

`--json` writes the same admission as JSON ([schema](../schema/release-admission-1.0.schema.json)): the
result, the artifact, the expected source, the five controls with reason and remediation, the SHA-256
of the GitHub CLI and of the bundle, the attested revision, ref, signer and run, the evidence digest
with its finding counts, and the inventory by scope.

### How provenance is verified

Devkit holds no key, no certificate authority and no trust root. Verification is done by the GitHub CLI
the caller names with `--gh`, admitted by `--gh-sha256` before each of its two runs
([SPEC-007](../spec/SPEC-007-provider-admission.md)). Both run in a private working directory that is
removed afterwards, with a fixed environment and no token:

1. `gh attestation trusted-root` fetches the Sigstore trust roots, which Sigstore and GitHub manage and
   distribute through TUF. When this run fails the control is `incomplete` (`trust-roots-unavailable`),
   so a network problem is never reported as a rejected artifact.
2. `gh attestation verify <artifact> --repo <repository> --bundle <bundle> --custom-trusted-root <roots>
   --deny-self-hosted-runners --format json` verifies the bundle against those roots for the artifact and
   the repository. It reads local files only; when it fails, the control is `failed` (`not-verified`).

Devkit then compares what the CLI reports from the signing certificate with the expected source. The
certificate is issued by Sigstore for the workflow run, so the workflow that built the artifact cannot
choose its fields. All of these have to hold for one verified attestation:

| Field | Expected |
|---|---|
| Predicate type | `https://slsa.dev/provenance/v1` |
| Subject | A SHA-256 equal to the digest Devkit computed from the artifact |
| Issuer | `https://token.actions.githubusercontent.com` |
| Source repository | `https://github.com/<repository>`, compared without regard to case |
| Source revision | `--revision` |
| Source ref | `--ref` |
| Signer | The workflow file `--workflow` of the same repository, at the same ref and revision |
| Runner | `github-hosted` |

Nothing the CLI prints is repeated. A reason is one of the fixed words above, and the revision, ref,
signer and run shown in the report are certificate fields of the expected form, or are left out.

### Producing the inputs

| Input | How it is produced |
|---|---|
| `--checksum` | `sha256sum kcode.phar > kcode.phar.sha256`, run in the directory of the artifact by the job that built it |
| `--provenance` | The `bundle-path` output of [`actions/attest`](https://github.com/actions/attest) in the workflow that built the artifact, or the file `gh attestation download` writes. One JSON document or one for each line; the file name does not matter |
| `--sbom` | `kcode sbom` on the candidate revision |
| `--evidence`, `--evidence-sha256` | `kcode security:scan --state=clean --json=<file>` on a clean checkout of the candidate revision, with `composer-audit` and, when the project has a toolchain lock, `composer-audit-toolchain`. The SHA-256 is the one the scan summary prints; carry it apart from the file |
| `--config`, `--policy` and their SHA-256 | The owner documents that scan ran with |
| `--gh`, `--gh-sha256` | A GitHub CLI release the caller downloaded and checked. The command is validated with 2.106.1 |

The jobs `PHAR Build Smoke Test`, `Release Candidate Attestation` and `Release Candidate Admission` of
[CI](../../.github/workflows/ci.yml) are a working example. The first assembles the candidate of the
revision with a read-only token. The second holds the permissions `id-token: write` and
`attestations: write`, runs no project code and attests the bytes whose digest the first job reported.
The third runs the gate with a read-only token.

### Limits of the release admission

- Linux only. On another system the control `provenance` is `incomplete` (`unsupported-platform`).
- GitHub artifact attestations only: SLSA build provenance of a github.com repository, signed for a
  GitHub Actions workflow on a GitHub-hosted runner. Self-hosted runners, GitHub Enterprise Server,
  other CI systems and other signatures (cosign keys, GPG) are not supported. The signer has to be a
  workflow file of the expected repository, so an attestation signed by a reusable workflow of another
  repository is a `workflow-mismatch`.
- Validated with GitHub CLI 2.106.1 only. A release that reports the verification in another form gives
  `unsupported-output`.
- Each run needs HTTPS access to `tuf-repo-cdn.sigstore.dev` and `tuf-repo.github.com`. Nothing is
  cached between runs, and there is no option to supply trust roots.
- The GitHub API is not queried. The repository is compared with the name recorded in the certificate
  when the attestation was created, so a repository that was renamed, or a name that now belongs to
  another owner, is not detected. `gh attestation verify` without `--bundle` covers that case.
- An attestation says which workflow run built these bytes from which revision. It does not say that the
  source or the build is free of defects, and it does not make the build reproducible. No SLSA level is
  claimed: none has been assessed.
- The checksum file comes from the same build as the artifact. It shows that the bytes did not change
  after the build, not who built them; that is what the attestation adds.
- The SBOM is read, not authenticated: the report records its SHA-256. The evidence is verified under
  the owner documents, but its revision, source digest and clean state are what the caller of
  `kcode security:scan` declared.
- A candidate that runs the gate on itself verifies itself: a compromised build could admit itself. Run
  the gate with a Devkit you already trust, or add an independent `gh attestation verify`, as the
  release workflow does.
- Licenses are reported, not judged, and no license policy exists.
- A checksum file is limited to 64 KiB, a bundle to 4 MiB, an SBOM to 16 MiB, the evidence to 8 MiB and
  each owner document to 64 KiB. Each run of the CLI is limited to two minutes and 4 MiB of output.

## Validation

- `tests/Fixtures/sbom` is the reference project: three scopes, a package in two scopes, one name at
  two versions in two locks, `replace` and `provide`, a branch version, an unresolved requirement and
  identified, unidentified and missing licenses.
- `tests/Fixtures/provenance` holds a public attestation: the Sigstore bundle of
  `gh_2.106.1_linux_amd64.tar.gz` of the GitHub CLI v2.106.1 release. With it the release admission is
  tested against a real attestation, the real CLI and the real trust roots, without attesting anything.
- PHPUnit: `QualityScriptCommandTest` (generator), `DependencyInventoryTest`, `DependencyReviewTest`
  and `SecurityDependenciesCommandTest`; for the release admission `ReleaseProvenanceTest` (59 tests,
  with a stand-in for the CLI), `ReleaseAdmissionTest` (74), `WorkspaceTest` (7) and
  `SecurityReleaseCommandTest` (62).
- `tests/supply-chain-real.php` runs 13 checks through the source launcher or the PHAR: the reference
  project, a project whose locks hold packages with known advisories audited by a real Composer, and
  this repository itself. With `--spdx` one more check compares the license identifiers the generator
  knows with the 613 of the schema. With `--gh` and `--archive` 14 more checks run the release
  admission: the attested archive with complete evidence is admitted, and it is not admitted when a
  byte changes (with the old checksum and with a new one), when another repository, workflow or
  revision is expected, when the evidence belongs to another revision, when the signature is changed or
  the file is no bundle, when the dependency audit holds a blocking finding, when the attestation, the
  evidence and the SBOM are missing, and when the CLI is not the pinned one.
- CI (`PHAR Build Smoke Test` job) runs that script for both launchers and validates every SBOM against
  the official CycloneDX 1.5 schema, and every review and every admission report against its schema.
  The three CycloneDX schema files come from revision `c320fc0f0b46873864927d9d5684eea7ba439728` of
  `CycloneDX/specification` and are checked by SHA-256 before use, as is the GitHub CLI archive.
- The same job assembles the candidate of the revision (PHAR, checksum, SBOM and the evidence of a scan
  with the six providers of `kcode security:scan` required, under a policy that blocks from severity
  `low`; until 1.6.0 the evidence of both dependency audits under a policy that blocked from `high`) and
  checks that the gate holds it back as `incomplete` while no attestation
  exists. On main, `Release Candidate Attestation` attests that PHAR and `Release Candidate Admission`
  checks that the gate admits it, rejects it with one byte appended, and holds it back when another
  revision is expected and when the evidence is missing. Nothing is published.

Run the regression locally after `composer install` and `kcode init`. The archive is the Linux x86-64
one of the GitHub CLI v2.106.1 release, and `--gh` the executable inside it:

```bash
php tests/supply-chain-real.php --composer="$(realpath "$(command -v composer)")" \
  --gh=/opt/gh_2.106.1_linux_amd64/bin/gh --archive=/opt/gh_2.106.1_linux_amd64.tar.gz
```

Validated on 2026-12-08 with PHP 8.4.21 on Linux, Composer 2.8.12 and 2.11.3, and `jsonschema` 4.25.1,
through the source launcher and the PHAR; the regression also passed with Composer 2.11.3 on PHP 8.4.27
with Xdebug 3.5.3 and OPcache loaded, in an image built from `php:8.4-cli`. The release admission was
validated on the same day with GitHub CLI 2.106.1 and both Composer releases on PHP 8.4.21, through the
source launcher and the PHAR. The CI runs of the accepted revision are in the
[roadmap status](SECURITY-ROADMAP.md#status).

## Release artifacts

A release carries the PHAR and, from 1.3.0 on, its SHA-256 checksum. The [release workflow](../../.github/workflows/release.yml)
publishes only after CI and Code Quality succeeded for the exact main revision, and the publishing job
compares the PHAR and release-note digests the candidate job produced
([SPEC-012](../spec/SPEC-012-ci-security-hardening.md)). From 1.8.0 on it publishes only from the
annotated tag of the version on that revision, whose signature GitHub verifies, and it adds
`kcode.cdx.json`, the SBOM of the release, which it writes from the locks after the PHAR
([ADR-029](../adr/ADR-029-release-from-a-signed-tag.md)). The checksum verifies bytes against a digest
the reader already trusts, not who built them.

Releases up to v1.3.1 carry no attestation. From 1.4.0 through 1.11.0, the release workflow attests the
PHAR as a GitHub artifact attestation (SLSA build provenance, signed through Sigstore with the identity
of the workflow run): a job that holds the signing permissions and runs no project code attests the
bytes the candidate job built, and the publishing job runs
`gh attestation verify kcode.phar --repo <repository> --bundle kcode.phar.sigstore.json --source-digest <revision> --signer-workflow <repository>/.github/workflows/release.yml --deny-self-hosted-runners`
before it creates the release. The bundle is published as the asset `kcode.phar.sigstore.json`.
From 1.12.0 on, the PHAR, checksum, SBOM and bundle come from the
successful main CI run. The release workflow verifies that the admission report binds them
to the exact run attempt and revision, and verifies the original CI provenance. Attestation
alone does not imply admission.

To verify a downloaded release that carries the attestation, with a GitHub CLI that has the
`attestation` command:

```bash
sha256sum -c kcode.phar.sha256
gh attestation verify kcode.phar --repo KaririCode-PHP/devkit \
  --signer-workflow KaririCode-PHP/devkit/.github/workflows/release.yml \
  --source-digest <commit of the release tag> --deny-self-hosted-runners
```

For a release promoted from main CI, use the signer workflow `.github/workflows/ci.yml` with
`--source-ref refs/heads/main`. The release notes identify the CI run.

That form asks GitHub for the attestation and needs `gh auth login`. With
`--bundle kcode.phar.sigstore.json` it verifies the downloaded bundle instead and needs no account. No
SLSA level is claimed for a release. See [Releases](../RELEASES.md) for the release procedure.

The executables the security commands run are admitted by a caller-supplied SHA-256
([SPEC-007](../spec/SPEC-007-provider-admission.md)); that does not verify a publisher.

Reproducible-build comparison, VEX and the integration of a dedicated workflow scanner are not
implemented. The [roadmap](SECURITY-ROADMAP.md) keeps them as conditional items that need a recorded
need and the maintainer's approval. The `semgrep-config` provider of the
[unified security scan](SECURITY-SCAN.md) checks GitHub Actions workflows with its own rules.
