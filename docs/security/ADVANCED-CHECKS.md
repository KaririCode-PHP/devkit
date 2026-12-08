# P3.2 and P3.3 — Opt-in advanced checks

This guide covers the checks that are never part of an ordinary run and that only an explicit command
starts. The container image scan (`kcode security:image`, P3.2) is described below and is unreleased.
The authorized application check (P3.3) is not implemented yet.

## Container image scan (`kcode security:image`)

```bash
kcode --no-docker security:image \
  --image=ghcr.io/<owner>/<image>@sha256:<digest> \
  --trivy=/opt/trivy/trivy --trivy-version=0.77.0 --trivy-sha256=<sha256> \
  --trivy-cache=/var/lib/kcode/trivy-cache \
  --policy=/etc/kcode/policy.json --policy-sha256=<sha256> \
  --revision="$(git rev-parse HEAD)" --state=clean \
  [--json=image-evidence.json] [--sarif=image.sarif]
```

Scans one container image for known vulnerabilities in its operating system packages and language
packages, with a [Trivy](https://github.com/aquasecurity/trivy) executable you approved, and applies
the owner policy. Only this command scans an image, and only the image it is given: `kcode quality`,
`kcode security:scan` and every other command never do, and `security:scan` refuses a configuration
that names the `trivy-image` provider.

A scan repeats what a vulnerability database says about the packages the scanner finds in the image.
It does not prove that the image is safe: a package the scanner cannot inventory, a vulnerability
without an advisory and a misconfiguration are not reported.

### When it applies

| Project | What applies |
|---|---|
| Builds and deploys no container image | Nothing. No DevKit command needs Docker, a container daemon, a registry or Trivy, and none looks for them. |
| Publishes an image to a registry that can be read anonymously | `--image=<repository>@sha256:<digest>`. The image is read from its registry, without credentials and without a container engine. |
| Builds an image locally, or keeps it in a private registry | Save the image to a file with a tool you already use, for example `docker save --output app.tar app:candidate`, and pass `--archive=<file>`. DevKit starts no such tool and holds no registry credential. |
| Image without a package inventory Trivy can read, for example one that holds only static files | Not applicable. The scan ends as incomplete, because nothing was checked; it is never reported as clean. |
| Kubernetes manifests, Helm charts, secrets inside an image, image configuration | Out of scope. Dockerfiles are covered by the [`semgrep-config` provider](SECURITY-SCAN.md#semgrep-configuration-rules-semgrep-config) of the unified scan. |

### Requirements

- A trusted Linux host with PHP 8.4 or newer, inside a Composer project. The command refuses to run in
  the DevKit container.
- A Trivy executable: a stable 0.x release, 0.71.1 or newer, given by its canonical path and its
  SHA-256. DevKit does not install or download Trivy. Validated with 0.71.1 and 0.77.0 on Linux x86-64.
- A cache directory that only its owner can write, given by its canonical path. Trivy keeps its
  vulnerability database there: a download of 145 MiB that takes 1.96 GB on disk (measured on
  2026-12-08). The database decides what is reported, which is why a directory that others can write
  is refused.
- Network access to the registry of the image, for `--image`, and to `mirror.gcr.io` or `ghcr.io`, from
  which Trivy downloads the database on the first scan and again when the database is a day old.
- The owner policy of the [unified security scan](SECURITY-SCAN.md#owner-documents) and its SHA-256.

A release archive of Trivy carries a GitHub artifact attestation. One way to obtain an executable and
the value for `--trivy-sha256`:

```bash
version=0.77.0
curl --fail --location --remote-name \
  "https://github.com/aquasecurity/trivy/releases/download/v${version}/trivy_${version}_Linux-64bit.tar.gz"
gh attestation verify "trivy_${version}_Linux-64bit.tar.gz" --repo aquasecurity/trivy
tar -xzf "trivy_${version}_Linux-64bit.tar.gz" trivy
sha256sum trivy
```

The two releases used for validation, as downloaded on 2026-12-08:

| Release | SHA-256 of `trivy_<version>_Linux-64bit.tar.gz` | SHA-256 of the `trivy` executable |
|---|---|---|
| 0.77.0 | `c9504e6ff8184b91e8e7266c84ad8538f76347f1e5488e07cb083855883cd9a6` | `ced1c210b96d6c27142c6d08b2abcd5a818cc3248c9d98deb23e8f93ed39ac37` |
| 0.71.1 | `3cbae37cd440cd8676e5ce9207fe460b5641c7579a17e9d00f8894928c41a88d` | `d7d5689d948fe88d33e49d8aed95b45a5d66e7ae8e3641259c60eff2c9983f55` |

### Options

Each option is given once, as `--name=value`. Exactly one of `--image` and `--archive` selects the
image.

| Option | Meaning |
|---|---|
| `--image` | Registry reference pinned by digest: `[<registry>[:<port>]/]<repository>@sha256:<64 hexadecimal characters>`, in lower case, at most 512 characters. A tag is refused, alone or with a digest, because a tag can name another image later. |
| `--archive` | Canonical path of a regular file: an image archive in the `docker save` format. |
| `--trivy`, `--trivy-version`, `--trivy-sha256` | The executable, its release and its SHA-256. An executable with another SHA-256 is not started. |
| `--trivy-cache` | The cache directory. |
| `--policy`, `--policy-sha256` | The owner policy and its SHA-256, from a channel the scanned project cannot change. |
| `--revision`, `--state` | The project revision the scan is recorded for (40 or 64 lowercase hexadecimal characters) and whether it had uncommitted changes (`clean` or `dirty`). The caller declares both; they are not measured. |
| `--json` | Write the canonical evidence JSON to this file. |
| `--sarif` | Write a SARIF 2.1.0 report to this file. |

The digest of a multi-platform index selected the `linux/amd64` image on the validation host, which is
`linux/amd64`. To scan another platform, give the digest of the manifest of that platform; this was
checked once by hand with the `linux/arm64` manifest of the pinned Alpine image.

### Result

A real run with Trivy 0.77.0 on the synthetic vulnerable image of the fixtures, under a policy that
blocks from `high`:

```text
Image archive, SHA-256 693089ddc571817d05314bb628c97b9ddb3817e2f750a572153a93b4f1a5fbf2
  Image ID: sha256:a58c3a94cc1a33603561c42f61e80745ced4a6661fa245d4957d11cd1cd409ab
  Operating system: alpine 3.10.2, end of service life
  Package inventories checked: alpine (os-pkgs), composer-vendor (lang-pkgs)

Security scan of revision 0ce3e860ee672144f1df6125906d0ca6a1ab390e (clean)
Policy: a finding of severity high or higher blocks; a finding of unknown severity always blocks.

  PROVIDER                   VERSION      STATUS       FINDINGS BLOCKING
  trivy-image                0.77.0       complete           11        8

Findings: 11, of which 8 block
  BLOCK  trivy-image: CVE-2019-14697 in package alpine/musl@1.1.22-r2 (severity critical, CWE-787, CVE-2019-14697)
  BLOCK  trivy-image: CVE-2016-10033 in package composer-vendor/phpmailer/phpmailer@v5.2.17 (severity critical, CWE-88, CVE-2016-10033)
  ...
  BLOCK  trivy-image: os-end-of-service-life in package os/alpine@3.10.2 (severity unknown)
  allow  trivy-image: CVE-2020-28928 in package alpine/musl@1.1.22-r2 (severity medium, CWE-787, CVE-2020-28928)
  ...

Result: failed. 8 finding(s) block.
Evidence SHA-256: 4c385f9cc7ec9cd492391e4e3b1f5b528b20a6cdc537fa0505c68c249a25b840
```

| Exit code | Meaning |
|---|---|
| 0 | The scan completed and no finding blocks. |
| 1 | The scan completed and findings block. |
| 2 | The scan is incomplete, Trivy is unavailable or the input is invalid. |

The summary lists the first 100 findings; the JSON and SARIF reports hold all of them. The evidence
follows the [evidence schema](../schema/security-evidence-1.0.schema.json) of the unified scan. Its
`source_sha256` is the identity of the image: the registry digest for `--image`, the SHA-256 of the
file for `--archive`. Its `revision` and `dirty` are the values of `--revision` and `--state`. The
image ID, the distribution release and the package inventories are printed and are not part of the
evidence.

A scan that did not complete is never a pass:

| Status | When | What to do |
|---|---|---|
| `unavailable` | The executable is missing, is not a canonical protected path or has another SHA-256. | Install the approved release and pass its values. |
| `timeout` | Trivy ran for more than 300 seconds. The first scan of a day also downloads the database. | Run again once the database is in the cache; check the network. |
| `error` | Trivy failed or its report was not admitted: the image does not exist or needs credentials, the registry or the database could not be reached, the file is no image archive, the image holds no package inventory, the report names another digest or another Trivy release, the exit status contradicts the report, or the archive changed during the scan. | Check the image, the network and the declared release. The message of Trivy is not repeated. |
| `error`, with the note "Trivy found more than can be listed" | The report holds more than 64 MiB or 10,000 vulnerabilities, or reading it does not fit the PHP memory limit. | Rebuild the image on a supported base image first, or raise the limit with `php -d memory_limit=<size>`. |

### What a finding holds

| Field | Value |
|---|---|
| `category`, `subject_kind` | `infrastructure`, `package` |
| `subject` | `<inventory type>/<package>@<installed version>`, for example `debian/openssl@3.0.11-1~deb12u2` or `composer-vendor/phpmailer/phpmailer@v5.2.17`. A character outside the subject alphabet becomes `_`. |
| `rule`, `occurrence` | The vulnerability identifier Trivy reports, for example `CVE-2019-14697` or `GHSA-f7hx-fqxw-rvvj`. |
| `severity` | The severity Trivy grades: `critical`, `high`, `medium`, `low` or `unknown`. An unknown severity always blocks. |
| `cve` | The identifier, when it is a CVE. |
| `cwe` | The first well-formed CWE Trivy lists. |
| `cvss_tenths`, `cvss_vector` | The CVSS version 3 score and vector, or else version 4, of the source Trivy took the severity from. Empty when that source gives none, so that score and severity never come from two sources. |
| `confidence` | `unknown`: Trivy states none. |

The title, the description, the links, the fixed version and the layer that Trivy reports are not
kept, and nothing Trivy prints is repeated. The same vulnerability of the same package version, found
in two places of the image, is one finding.

A distribution release that no longer receives security fixes is reported as the finding
`os-end-of-service-life` on `os/<family>@<release>`, with severity `unknown`: the vulnerability list
of such a release is no longer maintained, so the image is blocked whatever the policy.

### Tool evaluation

The roadmap asks for one mature external scanner. Trivy (Aqua Security, Apache-2.0) was evaluated on
2026-12-08 against the requirements of this capability; no other scanner was evaluated.

| Requirement | Finding |
|---|---|
| No Docker, daemon or registry of its own | One static executable. `--image-src=remote` reads a registry directly; `--input` reads an archive. Neither needs a container engine. |
| Image identity | The JSON report holds the image ID and the registry digests, which DevKit compares with the selected digest. |
| PHP projects | Reads operating system package databases and language inventories, among them `vendor/composer/installed.json`. |
| Pinned and verifiable | Release archives carry checksums and a GitHub artifact attestation. DevKit pins the executable by SHA-256 and compares the release named in each report with the declared one. |
| Vulnerability data | Downloaded by Trivy from public mirrors, without an account. DevKit keeps no vulnerability database of its own. |

Security history that shaped the integration:

- **CVE-2026-33634** (GHSA-69fq-xp46-6x23, March 2026): release 0.69.4 and the Docker Hub images
  0.69.5 and 0.69.6 were published by an attacker, and tags of the `trivy-action` and `setup-trivy`
  GitHub Actions were replaced. DevKit therefore downloads nothing, uses neither the actions nor the
  container image, and starts only an executable whose SHA-256 the owner declared.
- **CVE-2026-55092** (GHSA-mcj4-mphf-j9ff): path traversal through a crafted database artifact when
  the database repository is overridden, fixed in 0.71.1. That is the oldest supported release, which
  also leaves out 0.69.4 to 0.69.6. DevKit passes no database repository, and no `TRIVY_*` variable or
  configuration file reaches Trivy.
- **CVE-2026-63328**: path traversal in the plugin manager, fixed in 0.72.0. The supported releases
  0.71.1 and 0.71.2 are affected; DevKit never starts the plugin manager and gives Trivy an empty
  private home directory.
- **CVE-2026-54448**: archive expansion in the Helm misconfiguration scanner, fixed in 0.71.0. Only the
  vulnerability scanner is started.

A 1.x release is refused until it is validated: the report format is checked field by field.

### How Trivy is run

```text
trivy image --scanners=vuln --format=json --quiet --exit-code=3 --timeout=6m0s --disable-telemetry
  --skip-version-check --list-all-pkgs=false --cache-dir=<cache> --output=<private directory>/report.json
  (--image-src=remote <repository>@sha256:<digest> | --input=<archive>)
```

- Once, as a direct child without a shell, limited to 300 seconds; Trivy's own limit is set above that,
  so a slow scan ends as `timeout`. What Trivy prints is limited to 16 MiB and is never shown.
- In a new private directory that is removed afterwards. The working directory is empty, so a
  `trivy.yaml` or `.trivyignore` of the project cannot change the result. The image layers Trivy
  downloads and its report, which holds the advisory text, stay inside that directory.
- With the environment `PATH=/usr/bin:/bin`, a private `HOME` and a private `TMPDIR`, and nothing else:
  no registry credential, proxy setting, `TRIVY_*` variable or container socket is inherited.
- The archive is measured before the scan, and the scan is refused when the file is another one
  afterwards.

### Limits of the image scan

- Linux only, and validated on x86-64 only.
- Known vulnerabilities of inventoried packages only. Secrets, misconfigurations and licenses that
  Trivy can also report are not requested, and a result of any other class is refused.
- Anonymous registry access only. A private image is scanned from an archive.
- An archive is the `docker save` format, validated with Docker 29.0.0. Trivy 0.71.1 and 0.77.0 refuse
  a tar file of an OCI image layout, and an OCI layout directory is not accepted by `--archive`.
- No proxy variable reaches Trivy: a host that reaches the network only through a proxy cannot run the
  scan.
- A report over 64 MiB or 10,000 vulnerabilities is not listed, and five times the size of the report
  must be free under the PHP memory limit. With the default limit of 128 MiB that is a report of about
  24 MiB. The reports of five public images are in the
  [regression record](SECURITY-REGRESSION.md#measurements-on-public-images).
- The fixed version, the title and the links of an advisory are not reported: the finding schema has
  no field for them, and no scanner text is exported.
- One CVSS score at most, from the source of the severity. Version 2 vectors are not carried.
- A package or version name with characters outside the subject alphabet is reported with `_` in
  their place.
- Findings are not deduplicated against `composer-audit`: a vulnerable Composer package in the image
  is reported by both, under different providers and subjects.
- The database is whatever Trivy downloaded last; its date is not recorded in the evidence. Two scans
  of one image on different days can differ.
- Concurrent scans on one cache directory were not exercised, and neither was an image that holds Java
  archives, for which Trivy downloads a second database.
- The scan is not a sandbox. Trivy parses files of an image that may be hostile, with the permissions
  of the user who runs `kcode`.

### Validation

- `tests/Fixtures/security-image` holds four labeled fixtures. Three are text files from which the
  regression builds image archives itself, without a container engine: an image with Alpine 3.10.2,
  `musl` 1.1.22-r2 and PHPMailer 5.2.17, an image whose only package is not a published one, and an
  image without any inventory. The fourth names a public image pinned by digest, the Docker official
  image `alpine:3.10.2`; nothing of it is stored in the repository.
- PHPUnit: `ImageSelectionTest` (32 tests), `TrivyImageAdapterTest` (52 tests, with report shapes taken
  from real Trivy output) and `SecurityImageCommandTest` (52 tests, with a stand-in executable in place
  of Trivy).
- `tests/security-image-real.php` runs 28 checks with a real Trivy through the source launcher or the
  PHAR: the vulnerable image fails with every labeled vulnerability and none on the safe package; the
  evidence is bound to the archive or to the digest; severities and policy thresholds; no advisory
  text in any output; the clean image passes; the image without an inventory, a file that is no image,
  an unknown digest and an unreachable registry are incomplete; a missing or changed executable, an
  unsupported release, a release other than the declared one and references without a digest are
  refused or incomplete.

```bash
php tests/security-image-real.php --trivy=/opt/trivy/trivy --cache=/var/lib/kcode/trivy-cache
php tests/security-image-real.php --trivy=/opt/trivy/trivy --cache=/var/lib/kcode/trivy-cache --kcode=build/kcode.phar
```

Validated on 2026-12-08 with PHP 8.4.21 on Linux x86-64 and Trivy 0.71.1 and 0.77.0, through the source
launcher and the PHAR: 28 of 28 checks in each of the four runs, and every evidence and SARIF file
valid against its schema. Observed on these fixtures only: 11 of 11 labeled findings of the synthetic
image and 29 of 29 of the public image were reported, and none on the package labeled safe. That is
not a measure of detection in general. The measurements and the CI status are in
[Security regression and acceptance](SECURITY-REGRESSION.md#p32--container-image-scan).
