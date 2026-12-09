# CLI reference

[Handbook](README.md)

```text
kcode [--docker|--no-docker] command [options] [arguments]
```

Global flags before a literal -- override KCODE_DOCKER, then docker.enabled. --help and --version work without project context.

| Command | Behavior / options |
|---|---|
| init | Provision; --config, --lock, --skip-install |
| migrate | Preview --dry-run / --check; --keep-configs; -n / --no-interaction |
| test | PHPUnit; --suite=Unit, --coverage, --filter |
| analyse | PHPStan and Psalm |
| cs:fix | Apply fixes; --check is read-only |
| rector | Preview; --fix applies |
| format | Apply style and Rector |
| security | Composer audit |
| security:doctor (unreleased) | Pre-autoload trust-mode diagnostic; no scans or project execution |
| security:sca (unreleased) | Lock audit with a pinned Composer executable; --scope=project or toolchain; evidence JSON; exit 0, 1 or 2 |
| security:scan (unreleased) | Configured security providers in one run; summary, evidence JSON, SARIF; exit 0, 1 or 2 |
| security:dependencies (unreleased) | Dependency and license review by scope from an SBOM and scan evidence; summary and JSON; exit 0 or 2 |
| security:release (unreleased) | Release admission of a built artifact: checksum, GitHub artifact attestation, scan evidence and SBOM; summary and JSON; exit 0, 1 or 2 |
| quality | Style check, PHPStan, Psalm, PHPUnit |
| assure (unreleased) | The controls a profile selects as one decision; --profile=fast or standard, --plan, --evidence, --verify; exit 0, 1 or 2 |
| run | Execute installed binary by name, forwarding arguments |
| up | Start container; --build rebuilds |
| down | Stop/remove containers; --volumes can remove data |
| shell | Interactive shell |
| exec | Execute container command |
| ps | Container status |
| logs | Container logs; --follow |
| clean | Remove .kcode/build; --all purges .kcode |
| complexity (1.3.0+) | Method budgets; source directory and optional baseline |
| secret:scan (1.3.0+) | Credential patterns; --self-test |
| sbom (1.3.0+) | CycloneDX 1.5 from Composer locks; unreleased: dependency graph, scopes and unresolved requirements |
| coverage:evidence (1.3.0+) | Trusted coverage PHP export |
| evidence (1.3.0+) | Host Python diagnostics |
| docs:discover (unreleased) | Read-only documentation source inventory (JSON) |
| docs:lint (unreleased) | Bounded Markdown and relative link checks (JSON) |
| docs:provenance (unreleased) | Verify inventory bytes against Git HEAD (JSON) |
| docs:extract (unreleased) | Named PHP types and directly declared methods (JSON) |
| docs:examples (unreleased) | PHP example inventory and parse status (JSON); no execution |
| docs:verify (unreleased) | Minimum documentation structure gate (JSON); see [Documentation](DOCUMENTATION.md) |

```bash
kcode test --suite=Unit
kcode test --filter=testExample
kcode run phpstan analyse --no-progress
kcode run psalm --show-info=false
kcode cs:fix --check
kcode rector
kcode security
```

Generic run requires a binary name, not a path; searches .kcode/vendor/bin then vendor/bin; returns 127 if missing. Add optional tools through devkit.php tools. Archive reports before cleaning. Review migration and formatting changes before committing.

```mermaid
flowchart LR
    A["Prepare"] --> B["Style check"] --> C["PHPStan"] --> D["Psalm"] --> E["PHPUnit"] --> F["QualityReport"]
```

A standard pipeline pass is not mutation or release certification. See [Evidence](EVIDENCE.md) and [Docker](DOCKER.md).

### Explicit startup trust mode (unreleased)

Use an independently verified launcher and trusted PHP runtime. The following
invocations do not load the target project's Composer autoloader or devkit.php:

```bash
kcode --untrusted security:doctor
KCODE_UNTRUSTED=1 kcode security:doctor
```

In untrusted mode every other command, including help, version, Docker and
read-only-looking commands, is refused with exit 2. The exact doctor command
reports mode, not scan results. No project is inspected. The flag is recognized
before a literal --. Environment values are 0, 1 or empty/unset; invalid values
are refused. Either opt-in is sufficient. Default execution remains legacy
trusted mode; no automatic trust inference. KCODE_NO_PROVISION is not a trust
boundary. Do not execute a launcher supplied by an untrusted checkout.

### Documentation quality gates (opt-in)

- `kcode docs:coverage [--min=0..100]`: direct API candidate PHPDoc presence, JSON.
- `kcode docs:examples:verify [--require-complete]`: tokenizer syntax gate, JSON, no example execution.

Both run on the host and do not modify the existing quality pipeline.

- `kcode docs:references`: bounded local Markdown anchor check.
- `kcode docs:quality [--min=0..100] [--require-complete] [--provenance]`: aggregate documentation gates.

- `kcode docs:architecture`: declaration dependency graph, coupling and strongly connected components (JSON, host).

`kcode docs:architecture [--forbid=SourceNamespace:TargetNamespace]` also reports namespace metrics and checks optional forbidden internal dependency prefixes.

- `kcode docs:traceability [--require-manifest]`: verify explicit source/symbol links against the inventory; JSON, host, opt-in.

- `kcode docs:export [--provenance]`: versioned knowledge JSON with section digests and optional scoped Git provenance. Redirect output outside inventoried paths.

- `kcode docs:export --release=TAG`: verify local release tag and export with provenance.
- `kcode docs:export:verify [--publication] FILE`: independent artifact admission checks.
- `kcode docs:federate [--publication] FILE...`: build a cross-component index from admitted artifacts.

- `kcode docs:traceability:coverage [--strict]`: explicit specification/contract link coverage.
- `kcode docs:evidence:verify [--strict]`: pinned evidence digest verification.

- `kcode docs:portal [--preview] FILE...`: deterministic version-scoped portal route and search catalog from admitted knowledge artifacts. Default requires release admission.

- `kcode docs:portal:content [--preview] FILE`: verify the local source inventory and hydrate portal page payloads; JSON, host.

## Pinned Composer audit (unreleased)

```bash
kcode --no-docker security:sca \
  --composer=/usr/local/bin/composer --composer-version=2.11.3 --composer-sha256=<sha256> \
  --composer-home=/var/lib/kcode/composer-home \
  --revision="$(git rev-parse HEAD)" --source-sha256="$(sha256sum composer.lock | cut -d' ' -f1)" --state=clean
```

Audits `composer.lock` with a Composer executable you approved (stable 2.x, 2.8.0 or newer) and prints
canonical evidence JSON. Every option shown is required. `--scope=toolchain` audits `.kcode/composer.lock`
instead, as a separate provider. Exit 0: complete, no finding. Exit 1: complete, with advisories or
abandoned packages. Exit 2: incomplete or refused. It runs on a trusted Linux host only and needs a
dedicated Composer home and access to the advisory source. Legacy `kcode security` is unchanged.
See the [Composer security provider](security/COMPOSER-PROVIDER.md) for requirements, refusals and limits.

## Unified security scan (unreleased)

```bash
kcode --no-docker security:scan \
  --config=/etc/kcode/security.json --config-sha256=<sha256> \
  --policy=/etc/kcode/policy.json --policy-sha256=<sha256> \
  --revision="$(git rev-parse HEAD)" --source-sha256=<sha256> --state=clean \
  [--only=<provider>[,<provider>...]] [--json=<file>] [--sarif=<file>]
```

Runs the providers an owner configuration names (`composer-audit`, `composer-audit-toolchain`,
`psalm-taint`, `gitleaks`, `semgrep`, and `semgrep-config` for `composer.json`, GitHub Actions
workflows, Dockerfiles and PHP ini files), each with an executable pinned by path and SHA-256, and applies
the owner policy. It prints a summary and can write canonical evidence JSON and SARIF 2.1.0. Exit 0:
every required provider completed and no finding blocks. Exit 1: every selected provider completed and
findings block. Exit 2: a provider is missing or did not complete, or the input is invalid. Gitleaks and
Semgrep are optional installs; DevKit installs no tool. It runs on a trusted Linux host only and is not
part of `kcode quality`. Legacy `kcode security`, `kcode secret:scan` and `kcode sbom` are unchanged.
See the [unified security scan](security/SECURITY-SCAN.md) for the documents, providers and limits.

## Container image scan (unreleased)

```bash
kcode --no-docker security:image \
  (--image=<repository>@sha256:<digest> | --archive=<file>) \
  --trivy=/opt/trivy/trivy --trivy-version=0.77.0 --trivy-sha256=<sha256> \
  --trivy-cache=/var/lib/kcode/trivy-cache \
  --policy=/etc/kcode/policy.json --policy-sha256=<sha256> \
  --revision="$(git rev-parse HEAD)" --state=clean [--json=<file>] [--sarif=<file>]
```

Scans one explicitly selected container image for known vulnerabilities with a Trivy executable pinned
by path and SHA-256 (stable 0.x, 0.71.1 or newer) and applies the owner policy. The image is a registry
reference pinned by digest, read from its registry without credentials, or an archive in the
`docker save` format; no Docker, containerd or Podman is used, and a tag is refused. The evidence is
bound to the image digest or to the SHA-256 of the archive. Exit 0: the scan completed and no finding
blocks. Exit 1: the scan completed and findings block. Exit 2: the scan is incomplete, Trivy is
unavailable or the input is invalid. The command is opt-in: no other command scans an image, DevKit
installs no scanner, and a project without an image needs none. It runs on a trusted Linux host only.
See [opt-in advanced checks](security/ADVANCED-CHECKS.md) for the requirements, the findings and the
limits.

## Authorized application scan (unreleased)

```bash
kcode --no-docker security:dast --target=http://127.0.0.1:<port> \
  --authorization=/etc/kcode/active-scan.json --authorization-sha256=<sha256> \
  --zap=/opt/zap/ZAP_2.17.1/zap.sh --zap-version=2.17.1 --zap-sha256=<sha256> \
  --policy=/etc/kcode/policy.json --policy-sha256=<sha256> \
  --revision="$(git rev-parse HEAD)" --state=clean \
  [--java-home=<dir>] [--max-seconds=<1-300>] [--json=<file>] [--sarif=<file>]
```

Attacks one running application with a ZAP release pinned by path and SHA-256 (stable 2.x, 2.17.1 or
newer, with Java 17 or newer) and applies the owner policy to what ZAP reports. This is an active scan:
ZAP crawls the application, submits its forms and sends attack requests, so the target must be a
disposable copy without real data, isolated by you. The target is an origin of the loopback interface
over plain HTTP on a port from 1024 to 65535, and an owner authorization document, admitted by its
SHA-256, must list it; any other target is refused before ZAP starts. DevKit starts neither the
application nor any isolation. The scan is limited to 300 seconds, and a result that names any other
site is discarded. Exit 0: the scan completed and no finding blocks. Exit 1: the scan completed and
findings block. Exit 2: the scan is incomplete, ZAP is unavailable, the target is not authorized or
the input is invalid. The command is opt-in: no other command sends a request to an application,
DevKit installs neither ZAP nor Java, and a project without an HTTP interface needs none. It runs on a
trusted Linux host only. See
[opt-in advanced checks](security/ADVANCED-CHECKS.md#authorized-application-scan-kcode-securitydast)
for the risks, the requirements, the findings and the limits.

## Dependency inventory and review (unreleased)

```bash
COMPOSER_ROOT_VERSION=1.4.0 kcode sbom sbom.cdx.json
kcode security:dependencies --sbom=sbom.cdx.json [--evidence=evidence.json] [--json=review.json]
```

`kcode sbom` writes a CycloneDX 1.5 document from the Composer locks: every locked package with its
scope (runtime, development, toolchain), the dependency graph the locks resolve and the requirements
no locked package satisfies. `kcode security:dependencies` reads that document and, optionally, the
evidence JSON of `security:scan` or `security:sca`, and reviews the packages by scope: the licenses
each one declares and the dependency-audit findings recorded for it. A missing or unidentified license
is reported as such, never as acceptable. Exit 0: the review was produced. Exit 2: an input was not
admitted or the evidence does not belong to the SBOM. The command runs no tool and does not decide
whether findings block; `security:scan` does. See [supply chain](security/SUPPLY-CHAIN.md) for the
document content and the limits.

## Release admission (unreleased)

```bash
kcode security:release \
  --artifact=kcode.phar --checksum=kcode.phar.sha256 --provenance=kcode.phar.sigstore.json \
  --gh=/opt/gh/bin/gh --gh-sha256=<sha256> \
  --repository=<owner>/<name> --revision="$(git rev-parse HEAD)" --ref=refs/heads/main \
  --workflow=.github/workflows/ci.yml \
  --sbom=sbom.cdx.json --evidence=evidence.json --evidence-sha256=<sha256> \
  --config=/etc/kcode/security.json --config-sha256=<sha256> \
  --policy=/etc/kcode/policy.json --policy-sha256=<sha256> [--json=<file>]
```

Decides whether a built artifact may be released as the build of an expected source revision. Five
controls give one result: the artifact matches its `sha256sum` checksum; its GitHub artifact
attestation verifies against the Sigstore trust roots and names the repository, revision, ref and
workflow, on a GitHub-hosted runner; the `security:scan` evidence of that revision verifies, holds no
blocking finding and holds the completed dependency audits; the SBOM has no unresolved requirement and
agrees with the evidence; the licenses are reported. Exit 0: admitted. Exit 1: rejected, every control
was evaluated and at least one failed. Exit 2: incomplete, a control could not be evaluated, or the
input is invalid. The attestation is verified by a GitHub CLI pinned by path and SHA-256 (validated
with 2.106.1); DevKit holds no key and no trust root, signs nothing, publishes nothing and uses no
GitHub token. Linux host only, with HTTPS access to the Sigstore trust-root repositories. See
[supply chain](security/SUPPLY-CHAIN.md#release-admission-kcode-securityrelease) for the controls, the
reasons and the limits.

## Unified assurance run (unreleased)

```bash
kcode assure --plan
kcode assure --profile=fast
kcode assure
kcode assure --evidence=build/assurance \
  --revision="$(git rev-parse HEAD)" \
  --source-sha256="$(git archive --format=tar HEAD | sha256sum | cut -d' ' -f1)" --state=clean \
  [--security-config=<file> --security-config-sha256=<sha256> \
   --security-policy=<file> --security-policy-sha256=<sha256>]
kcode assure --verify=build/assurance --sha256=<sha256> \
  --revision=<commit> --source-sha256=<sha256> --state=clean [the four --security options]
```

Runs the controls a profile selects and gives one result. A control is an existing `kcode` command,
started by the same launcher and judged by its exit status: `assure` adds no check of its own, and
each of those commands stays available and unchanged on its own. `--plan` prints the controls that
would run, with their commands, and runs nothing. Options are given once, as `--name=value`.

| Control | Command | Category | Findings status | `fast` | `standard` |
|---|---|---|---|---|---|
| `style` | `kcode cs:fix --check` | quality | 4, 8, 12 | required | required |
| `static-analysis` | `kcode analyse` | quality | 1, 2 | required | required |
| `tests` | `kcode test` | quality | 1, 2 | — | required |
| `mutation` | `kcode run infection` | quality | 1 | — | — |
| `complexity` | `kcode complexity` | complexity | 1 | — | — |
| `architecture` | `kcode docs:architecture` | architecture | 1 | — | — |
| `documentation` | `kcode docs:export` | documentation | 1 | — | — |
| `dependencies` | `kcode security` | security | 1, 2, 3 | — | required |
| `secrets` | `kcode secret:scan` | security | 1 | — | — |
| `security-scan` | `kcode security:scan` | security | 1 | — | optional |

There are two profiles, `fast` and `standard`; without `--profile` the run uses the one `devkit.php`
names, or `standard`. A project adds, changes or removes controls per profile in `devkit.php`: see
[assurance profiles](CONFIGURATION.md#assurance-profiles-unreleased). The controls run in the order
of the table, and each one runs even when an earlier one failed. No profile and no project setting
makes `assure` start `security:image` or `security:dast`.

| Status | Meaning | Reason |
|---|---|---|
| `passed` | The command ended with exit status 0. | `completed` |
| `failed` | The command ended with a status it uses for findings. | `findings` |
| `unavailable` | The control cannot run here. | `tool-not-installed`: a tool of the control is not in the toolchain, or its command ended with status 127. `inputs-not-supplied`: `security-scan` without the declared source and the four `--security` options. |
| `error` | The command ended with any other status, or left no admissible report. | `unexpected-exit-status`, `report-not-admitted`, `report-not-written` |

The result is `passed` (exit 0) when every control passed or is optional and unavailable, `failed`
(exit 1) when every control completed and at least one reported findings, and `incomplete` (exit 2)
when a control ended in an error or a required control is unavailable. Exit 2 is also given for
invalid arguments, for settings in `devkit.php` that are not accepted, when the toolchain cannot be
prepared and when a summary cannot be recorded or does not verify. An optional control that runs
counts like any other. The output of a control is printed below its line only when the control did
not pass.

`static-analysis` needs both PHPStan and Psalm: when one is not installed the control is
`unavailable`, while `kcode analyse` on its own skips the missing tool. `security-scan` needs the
source the run is declared for (`--revision`, `--source-sha256`, `--state`) and the owner documents of
[`security:scan`](security/SECURITY-SCAN.md) with their SHA-256; `assure` passes them on unchanged.
With `--docker`, each tool command runs through the container as it does on its own; `architecture`,
`documentation` and `security-scan` always run on the host, and `security-scan` on Linux only.

`--evidence` writes `assurance.json` and the reports of the controls into an existing directory, and
`--verify` checks such a directory against a digest and a source obtained apart from it: see the
[assurance summary](EVIDENCE.md#assurance-summary-unreleased). The
[adoption guide](ADOPTION.md#unified-assurance-workflow-unreleased) holds the procedure, the required
and optional tools and the limits.
