# Opt-in advanced checks

[Handbook](../README.md) · [Unified security scan](SECURITY-SCAN.md) · [CLI](../CLI.md#container-image-scan)

This guide covers the checks that are never part of an ordinary run and that only an explicit command
starts: the container image scan (`kcode security:image`) and the
[authorized application scan](#authorized-application-scan-kcode-securitydast)
(`kcode security:dast`). Both commands exist since 1.4.0.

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
| Builds and deploys no container image | Nothing. No Devkit command needs Docker, a container daemon, a registry or Trivy, and none looks for them. |
| Publishes an image to a registry that can be read anonymously | `--image=<repository>@sha256:<digest>`. The image is read from its registry, without credentials and without a container engine. |
| Builds an image locally, or keeps it in a private registry | Save the image to a file with a tool you already use, for example `docker save --output app.tar app:candidate`, and pass `--archive=<file>`. Devkit starts no such tool and holds no registry credential. |
| Image without a package inventory Trivy can read, for example one that holds only static files | Not applicable. The scan ends as incomplete, because nothing was checked; it is never reported as clean. |
| Kubernetes manifests, Helm charts, secrets inside an image, image configuration | Out of scope. Dockerfiles are covered by the [`semgrep-config` provider](SECURITY-SCAN.md#semgrep-configuration-rules-semgrep-config) of the unified scan. |

### Requirements

- A trusted Linux host with PHP 8.4 or newer, inside a Composer project. The command refuses to run in
  the Devkit container.
- A Trivy executable: a stable 0.x release, 0.71.1 or newer, given by its canonical path and its
  SHA-256. Devkit does not install or download Trivy. Validated with 0.71.1 and 0.77.0 on Linux x86-64.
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
| `unavailable` | The executable is missing, is not a canonical protected path or has another SHA-256. A path written with a `.`, `..` or empty segment is refused before, as an invalid argument (since 1.5.0). | Install the approved release and pass its values. |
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
of such a release is no longer maintained, so the image is blocked whatever the policy. Trivy marks
such a release with `"EOSL": true` in the record of the operating system, and leaves both out when it
detects none. A record that is not an object, or an `EOSL` that is not `true` or `false`, is not read
as a maintained release: the report is refused and the scan is incomplete (since 1.5.0).

### Tool evaluation

The roadmap asks for one mature external scanner. Trivy (Aqua Security, Apache-2.0) was evaluated on
2026-12-08 against the requirements of this capability; no other scanner was evaluated.

| Requirement | Finding |
|---|---|
| No Docker, daemon or registry of its own | One static executable. `--image-src=remote` reads a registry directly; `--input` reads an archive. Neither needs a container engine. |
| Image identity | The JSON report holds the image ID and the registry digests, which Devkit compares with the selected digest. |
| PHP projects | Reads operating system package databases and language inventories, among them `vendor/composer/installed.json`. |
| Pinned and verifiable | Release archives carry checksums and a GitHub artifact attestation. Devkit pins the executable by SHA-256 and compares the release named in each report with the declared one. |
| Vulnerability data | Downloaded by Trivy from public mirrors, without an account. Devkit keeps no vulnerability database of its own. |

Security history that shaped the integration:

- **CVE-2026-33634** (GHSA-69fq-xp46-6x23, March 2026): release 0.69.4 and the Docker Hub images
  0.69.5 and 0.69.6 were published by an attacker, and tags of the `trivy-action` and `setup-trivy`
  GitHub Actions were replaced. Devkit therefore downloads nothing, uses neither the actions nor the
  container image, and starts only an executable whose SHA-256 the owner declared.
- **CVE-2026-55092** (GHSA-mcj4-mphf-j9ff): path traversal through a crafted database artifact when
  the database repository is overridden, fixed in 0.71.1. That is the oldest supported release, which
  also leaves out 0.69.4 to 0.69.6. Devkit passes no database repository, and no `TRIVY_*` variable or
  configuration file reaches Trivy.
- **CVE-2026-63328**: path traversal in the plugin manager, fixed in 0.72.0. The supported releases
  0.71.1 and 0.71.2 are affected; Devkit never starts the plugin manager and gives Trivy an empty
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
- PHPUnit: `ImageSelectionTest` (32 tests), `TrivyImageAdapterTest` (82 tests, with report shapes taken
  from real Trivy output) and `SecurityImageCommandTest` (57 tests, with a stand-in executable in place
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

## Authorized application scan (`kcode security:dast`)

```bash
kcode --no-docker security:dast \
  --target=http://127.0.0.1:8080 \
  --authorization=/etc/kcode/active-scan.json --authorization-sha256=<sha256> \
  --zap=/opt/zap/ZAP_2.17.1/zap.sh --zap-version=2.17.1 --zap-sha256=<sha256> \
  --policy=/etc/kcode/policy.json --policy-sha256=<sha256> \
  --revision="$(git rev-parse HEAD)" --state=clean \
  [--java-home=<dir>] [--max-seconds=<1-300>] [--json=dast-evidence.json] [--sarif=dast.sarif]
```

Attacks one running application with a [ZAP](https://www.zaproxy.org/) release you approved (the tool
known as OWASP ZAP) and applies the owner policy to what ZAP reports. ZAP crawls the application from
its root, submits its forms and sends requests built to break it, such as SQL injection, cross-site
scripting and path traversal payloads. This is an active scan: it can change and damage the
application it is aimed at.

Only this command starts an active scan, and only against the target it is given. `kcode quality`,
`kcode security:scan` and every other command never send a request to an application, and
`security:scan` refuses a configuration that names the `zap-dast` provider.

Read this before the first run:

- **Scan a disposable copy only.** The scan submits every form it finds, so it creates, changes and
  deletes whatever the application lets an anonymous visitor create, change and delete. Use test data
  and no real credential.
- **Isolate the application yourself.** Devkit starts neither the application nor any isolation, and
  it is not a sandbox. An application under attack may call other systems on its own: send mail, call
  an API, fetch an address it was given. Run it where it reaches nothing that matters, for example in
  a container or a network namespace without a route to other networks.
- **Know what answers at the port.** A loopback port can be a tunnel, a port forward or a published
  container port that leads to another system. The authorization is the statement of the owner that
  whatever answers there may be attacked; Devkit cannot check it.

A scan that finds nothing does not prove that the application is safe: only what an anonymous crawl
reaches is attacked, with the rules ZAP ships.

### When the active scan applies

| Project | What applies |
|---|---|
| Library, command-line tool or anything else without an HTTP interface | Nothing. No Devkit command needs ZAP or Java, and none looks for them. |
| Web application or HTTP API that can be started on the loopback interface of the host with test data | `--target=http://127.0.0.1:<port>`. Start the application yourself, the way its own tests do. |
| Application that needs TLS, a host name, a path prefix or a port below 1024 | Start a copy over plain HTTP on a loopback port from 1024. Nothing else is accepted. |
| Staging and production systems, and any other machine | Refused: an address outside the loopback network `127.0.0.0/8` cannot be given. |
| Pages behind a sign-in, routes no page links to, navigation built by JavaScript | Not reached. See the [limits](#risks-and-limits-of-the-active-scan). |

### Requirements of the active scan

- A trusted Linux host with PHP 8.4 or newer, inside a Composer project. The command refuses to run in
  the Devkit container.
- An extracted ZAP release: a stable 2.x release, 2.17.1 or newer, whose launcher `zap.sh` is given by
  its canonical path and its SHA-256. The installation directory, its `lib` and `plugin` directories
  and `zap-<version>.jar` must be writable by their owner only. Devkit does not install or download
  ZAP. Validated with 2.17.1 on Linux x86-64.
- Java 17 or newer, which ZAP 2.17 requires: `java` in `/usr/bin` or `/bin`, or the installation named
  by `--java-home`. Validated with OpenJDK 17.
- About 300 MB free in the temporary directory: ZAP unpacks its add-ons into a private directory there
  (185 MB after a scan of the fixtures). The path of that directory may hold letters, digits and the
  characters `/ . _ + -` only, because it is passed to Java as an option.
- The application, already running, on an address of the loopback network over plain HTTP, on a port
  from 1024 to 65535.
- The owner policy of the [unified security scan](SECURITY-SCAN.md#owner-documents) and the
  authorization below, each with its SHA-256.

Authorization ([schema](../schema/active-scan-authorization-1.0.schema.json)): the origins that may be
attacked, as these exact bytes, with the two keys in this order, the origins in ascending byte order,
no space and no line break:

```json
{"authorized_targets":["http://127.0.0.1:8080"],"schema_version":"1.0"}
```

It lists one to sixteen origins and holds at most 64 KiB. Keep the document and its SHA-256 where the
scanned project cannot change them, like the policy. A target the document does not list is refused
before ZAP is started.

```bash
printf '%s' '{"authorized_targets":["http://127.0.0.1:8080"],"schema_version":"1.0"}' > active-scan.json
sha256sum active-scan.json
```

A ZAP release carries no signed attestation. One way to obtain a release and the value for
`--zap-sha256`:

```bash
version=2.17.1
curl --fail --location --remote-name \
  "https://github.com/zaproxy/zaproxy/releases/download/v${version}/ZAP_${version}_Linux.tar.gz"
sha256sum "ZAP_${version}_Linux.tar.gz"
tar -xzf "ZAP_${version}_Linux.tar.gz"
sha256sum "ZAP_${version}/zap.sh"
```

The release used for validation, as downloaded on 2026-12-08. The first value is also the digest GitHub
records for the release file:

| Release | SHA-256 of `ZAP_<version>_Linux.tar.gz` | SHA-256 of `zap.sh` |
|---|---|---|
| 2.17.1 | `422ef5424c291a6ed7154894e83df3f4e6fbad511465c0ceaf0fc47b0eb24a58` | `55113d1909e0335d52692f13892cd1a5b5a237243f101bfa95b6e7472a0d706d` |

### Options of the active scan

Each option is given once, as `--name=value`.

| Option | Meaning |
|---|---|
| `--target` | Origin of the application: `http://127.<0-255>.<0-255>.<0-255>:<port>`, with a port from 1024 to 65535 and nothing after it. A host name, `https`, a path, another address and a port below 1024 are refused. The whole origin is scanned. |
| `--authorization`, `--authorization-sha256` | The authorization and its SHA-256, from a channel the scanned project cannot change. The target must be one of its origins. |
| `--zap`, `--zap-version`, `--zap-sha256` | The launcher `zap.sh`, its release and its SHA-256. A launcher with another SHA-256 is not started. |
| `--policy`, `--policy-sha256` | The owner policy and its SHA-256, from a channel the scanned project cannot change. |
| `--revision`, `--state` | The project revision the scan is recorded for (40 or 64 lowercase hexadecimal characters) and whether it had uncommitted changes (`clean` or `dirty`). The caller declares both; they are not measured, and Devkit does not know which revision the running application was built from. |
| `--java-home` | Canonical path of the Java installation that runs ZAP. Without it, `java` is taken from `/usr/bin` or `/bin`. |
| `--max-seconds` | Time ZAP is given, from 1 to 300 seconds; 300 when omitted. A scan that is not done by then is stopped and is incomplete. |
| `--json` | Write the canonical evidence JSON to this file. |
| `--sarif` | Write a SARIF 2.1.0 report to this file. |

### Result of an active scan

A real run with ZAP 2.17.1 on the application with weaknesses of the fixtures, under a policy that
blocks from `high`:

```text
Active scan of http://127.0.0.1:6100
  Target SHA-256: 8f6dd585da9633f9b7fe4f792df802afa1d786b78e1e401cf4890cb29411c283
  Authorization SHA-256: b8e58c169f73619dc57381fa05254d59922f87c005916bb821bde190338ad72b

Security scan of revision aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa (clean)
Policy: a finding of severity high or higher blocks; a finding of unknown severity always blocks.

  PROVIDER                   VERSION      STATUS       FINDINGS BLOCKING
  zap-dast                   2.17.1       complete           30        5

Findings: 30, of which 5 block
  BLOCK  zap-dast: 20020-1 in control GET:/ (severity high, CWE-1395)
  BLOCK  zap-dast: 20019-1 in control GET:/go@to (severity high, CWE-601)
  BLOCK  zap-dast: 6-5 in control GET:/go@to (severity high, CWE-22)
  BLOCK  zap-dast: 40018 in control GET:/item@id (severity high, CWE-89)
  BLOCK  zap-dast: 40012 in control GET:/search@q (severity high, CWE-79)
  allow  zap-dast: 10038-1 in control GET:/ (severity medium, CWE-693)
  ...
  allow  zap-dast: 10054-1 in control POST:/login@session (severity low, CWE-1275)
  allow  zap-dast: 10111 in control POST:/login@user (severity info)

Result: failed. 5 finding(s) block.
Evidence SHA-256: de7f43e40c83127a4cab992774f7aeb1a5b3deae8fdc7464dd7e92a26c180846
```

| Exit code | Meaning |
|---|---|
| 0 | The scan completed and no finding blocks. |
| 1 | The scan completed and findings block. |
| 2 | The scan is incomplete, ZAP is unavailable, the target is not authorized or the input is invalid. |

The summary lists the first 100 findings; the JSON and SARIF reports hold all of them. The evidence
follows the [evidence schema](../schema/security-evidence-1.0.schema.json) of the unified scan. Its
`source_sha256` is the SHA-256 of the target origin, the value printed as `Target SHA-256`
(`printf '%s' 'http://127.0.0.1:8080' | sha256sum`). Its `revision` and `dirty` are the values of
`--revision` and `--state`. The origin itself and the SHA-256 of the authorization are printed and are
not part of the evidence.

A refusal happens before ZAP is started, with exit code 2 and one sentence: a target that is no
loopback origin, an authorization that is missing, changed or not canonical, a target the authorization
does not list, an unsupported release, an installation that is not the declared release or that others
can write, and a `--java-home` without an executable `bin/java`.

A scan that did not complete is never a pass:

| Status | When | What to do |
|---|---|---|
| `unavailable` | The launcher is missing, is not a canonical protected path or has another SHA-256. A path written with a `.`, `..` or empty segment is refused before, as an invalid argument (since 1.5.0). | Install the approved release and pass its values. |
| `timeout` | ZAP ran for longer than `--max-seconds`. It was stopped, and the application received part of the scan. There is no partial result. | Scan a smaller application, or give the scan its full 300 seconds. |
| `error` | ZAP failed or its report was not admitted: nothing answers at the target, Java is missing or older than 17, the temporary directory is full, the plan ended with an error or a warning, the report is missing, names another release, holds no site or holds a field Devkit does not know. | Check the application, Java, the free space and the declared release. The message of ZAP is not repeated. |
| `error`, with the note "ZAP reported a site or a request outside the authorized target" | The report names another site than the target, or a request outside it. The result is discarded, because something else may have been scanned. | Check what the application links and redirects to, and that no other process uses the proxy ZAP opens while it scans. |
| `error`, with the note "ZAP reported more than can be listed" | The report holds more than 8 MiB or 10,000 findings, reading it does not fit the PHP memory limit, or a request path with its input name takes more than 1,024 characters. | Scan a smaller copy of the application, or raise the limit with `php -d memory_limit=<size>`. |

### What an active scan finding holds

| Field | Value |
|---|---|
| `category`, `subject_kind` | `other`, `control` |
| `subject` | `<METHOD>:<path>` of the request ZAP raised the alert for, followed by `@<input>` when ZAP names the parameter, header or cookie: `GET:/item@id`, `POST:/login@session`. The query string is left out, because it holds the attack and can hold a token of the application. A character outside the subject alphabet becomes `_`. |
| `rule`, `occurrence` | The reference of the ZAP alert, for example `40018` (SQL injection) or `10054-1` (cookie without a `SameSite` attribute). ZAP documents its alerts by these references at <https://www.zaproxy.org/docs/alerts/>. |
| `severity` | The risk ZAP grades: `high`, `medium`, `low`, or `info` for an informational alert. ZAP has no grade above high, so no finding is `critical`. |
| `confidence` | The confidence ZAP states: `low`, `medium` or `high`. |
| `cwe` | The weakness ZAP assigns to the alert, when it assigns one. |
| `cve`, `cvss_tenths`, `cvss_vector`, `line` | Empty. |

A finding tells which request to look at, which input, and which rule: enough to find the handler in
the source and to read what ZAP says about the weakness and its remedy. The title, the description,
the solution, the attack string, the evidence and the response that ZAP reports are not kept, and
nothing ZAP prints is repeated. One alert raised for several requests is one finding for each request;
the same request under the same rule is one finding.

An informational alert describes something ZAP observed, such as a session cookie it identified, and
is no weakness by itself. It has the severity `info`, which blocks only under a policy that blocks from
`info`.

### Evaluation of ZAP

The roadmap asks for one established tool. ZAP (Zed Attack Proxy, Apache-2.0) was evaluated on
2026-12-08 with release 2.17.1 of 2026-11-29, by running it against disposable applications; no other
tool was evaluated.

| Requirement | Finding |
|---|---|
| Runs unattended and ends | `zap.sh -cmd -autorun <plan>` runs an automation plan without a desktop and ends with 0 when the plan succeeded, 1 after an error and 2 after a warning. A target that does not answer is an error. |
| Restricted scope | A context limits what the crawler and the active scanner request. ZAP reads each address of a context as a prefix: with `http://127.0.0.1:6100`, a test recorded 228 requests, attacks among them, to an application on port 61001 that the target linked to. With a final slash, and with everything but the exact origin excluded, the same test recorded none. |
| No request of its own | With `-silent` ZAP makes no update check. In a network namespace whose only route out is a counted interface, the scans of both fixtures sent no packet outside the loopback interface. |
| Listening sockets | ZAP always opens a proxy, on `localhost:8080` unless told otherwise, and ends when that port is taken; its receiver of out-of-band callbacks listens on every interface by default. Both can be moved to a chosen loopback address and port, and the API can be switched off. |
| Files outside its directory | Java reads neither `HOME` nor `TMPDIR`: until `user.home` and `java.io.tmpdir` were set, ZAP wrote preference files below the home directory of the user and the JVM a directory below `/tmp`. |
| Machine-readable result | The `traditional-json` report lists each alert with its reference, risk, confidence and CWE and the requests it was raised for, and names the release that wrote it. |
| Pinned and verifiable | Release files have published SHA-256 digests and no signed attestation. Devkit pins the launcher by SHA-256 and compares the release named in each report with the declared one. |
| No browser needed | One rule of the default policy, DOM XSS (40026), drives a browser. It is switched off: a browser makes requests of its own and outlives a stopped scan. |

A 3.x release is refused until it is validated: the report is checked field by field.

### How ZAP is run

```text
zap.sh -cmd -silent -dir <private directory>/zap -host 127.0.0.1 -port <free loopback port>
  -config api.enabled=false -config oast.callback.localaddr=127.0.0.1
  -config oast.callback.remoteaddr=127.0.0.1 -autorun <private directory>/plan.yaml
```

The plan Devkit writes has one context and five jobs. It is written as one line of JSON, which is also
YAML, and is equivalent to:

```yaml
env:
  contexts:
    - name: kcode
      urls: ["http://127.0.0.1:8080/"]
      excludePaths: ["^(?!http://127\\.0\\.0\\.1:8080(?:/.*)?$).*$"]
  parameters: {failOnError: true, failOnWarning: false, continueOnFailure: false, progressToStdout: false}
jobs:
  - {type: spider, parameters: {context: kcode}}
  - {type: passiveScan-wait, parameters: {}}
  - type: activeScan
    parameters: {context: kcode}
    policyDefinition: {rules: [{id: 40026, name: DOM XSS, threshold: "Off"}]}
  - {type: passiveScan-wait, parameters: {}}
  - {type: report, parameters: {template: traditional-json, reportDir: <private directory>, reportFile: report.json}}
```

- Once, as a direct child without a shell, limited to `--max-seconds`. The plan sets no time limit of
  its own, so a slow scan ends as `timeout` and never as a shorter scan that looks complete. What ZAP
  prints is limited to 16 MiB and is never shown.
- In a new private directory that is removed afterwards. It holds the home directory of ZAP, the home
  and temporary directories of Java, the plan and the report, which holds the attack strings and the
  responses of the application. The working directory is empty.
- With the environment `PATH=/usr/bin:/bin`, a private `HOME` and `TMPDIR`,
  `JAVA_TOOL_OPTIONS=-Duser.home=<private> -Djava.io.tmpdir=<private> -XX:-UsePerfData`, `JAVA_HOME`
  when `--java-home` is given, and nothing else: no proxy setting, credential or ZAP option of the
  caller is inherited.
- With every listening socket on `127.0.0.1`: the proxy on a port that was free just before the start
  and is not the port of the target, the callback receiver, and an internal server. The API is off.
- Only a run that ends with status 0 and leaves a report of the declared release is admitted. A report
  that names a site other than the target, or a request outside it, is discarded with its own note,
  and a report without any site is incomplete: ZAP lists every site it holds a request for.

### Risks and limits of the active scan

- Linux only. Validated on x86-64 with ZAP 2.17.1 and OpenJDK 17 only; a later 2.x release is accepted
  and was not run.
- Loopback addresses, plain HTTP and ports from 1024 only. The whole origin is the scope: a path prefix
  cannot be selected or left out.
- Anonymous only. No sign-in, session, token or header can be configured, so pages behind a sign-in
  are not reached.
- Only what the crawler reaches from the root by following links and submitting forms is attacked. No
  browser is used: navigation built by JavaScript is not followed, and the DOM XSS rule is off. No
  OpenAPI, GraphQL or SOAP description is imported, so an API no page links to is not found.
- 300 seconds at most, and no partial result. The two fixture applications, of seven routes each, took
  20 to 26 seconds, of which ZAP needs 5 to 8 to start; larger applications were not measured.
- The scan is not a sandbox and not a network control. The scope is enforced by ZAP, from the plan
  above, and checked afterwards in the report ZAP itself writes. What the application does on its own
  while it is attacked is outside that control. Isolate the application.
- While it scans, ZAP keeps a proxy open on a loopback port, and any process of the host can send
  requests through it. Such a request appears in the report as another site, and the result is
  discarded.
- The pin covers `zap.sh` only: not the program file, the add-ons or Java. Devkit checks that the
  installation directory, `lib`, `plugin` and `zap-<version>.jar` are writable by their owner only; it
  does not check each file, and it does not authenticate the publisher.
- The severities are the risk grades of ZAP, and its alerts include false alarms: on the fixture with
  weaknesses, ZAP 2.17.1 reports a path traversal (`6-5`, confidence low) for the redirect parameter of
  a route that opens no file.
- An alert that ZAP raises for many pages, such as a missing header, lists a sample of them that
  changes from run to run: scans of the same fixture reported 29 and 30 findings. The findings on a
  named input were the same in every run.
- A finding names a request, not a source line, and holds no description: the text of an alert stays
  with ZAP, and no scanner text is exported.
- The evidence records the SHA-256 of the origin, not the origin, the authorization or what answered at
  the port.
- A report over 8 MiB or 10,000 findings is not listed, five times the size of the report must be free
  under the PHP memory limit, and a request path with its input name over 1,024 characters ends the
  scan as incomplete.
- The launcher of ZAP lets Java use up to a quarter of the memory of the host.
- Two scans at the same time each get their own directory and proxy port; this was not exercised.

### Validation of the active scan

- `tests/Fixtures/security-dast` holds two disposable applications of one PHP file each, with the same
  seven routes: one with a reflected cross-site scripting weakness, an SQL injection, an open redirect
  and a session cookie without the `HttpOnly` and `SameSite` attributes, and one written safely. Both
  link and redirect to another origin that no scan may reach. They hold no real data.
- PHPUnit: `LoopbackTargetTest` (36 tests), `ActiveScanAuthorizationTest` (31 tests),
  `ZapDastAdapterTest` (106 tests, with report shapes taken from real ZAP output) and
  `SecurityDastCommandTest` (62 tests, with a stand-in launcher in place of ZAP).
- `tests/security-dast-real.php` runs 30 checks with a real ZAP through the source launcher or the
  PHAR. It serves the fixtures on a loopback port with the PHP built-in server, and a second listener
  whose port extends the port of the target and that must receive no request. The application with
  weaknesses fails with every labeled finding; the safe application passes and has none of them; no
  scanner text is in any output; a missing target, a missing authorization, an authorization file that
  does not exist or has another SHA-256, a target the authorization does not list, a target on another
  machine and a target given by name are refused before ZAP starts, without a request; a changed
  launcher, another release than the declared one and an unsupported release are not run; a scan over
  its time limit is stopped and incomplete, and leaves no process and no directory; a target where
  nothing listens is incomplete.

```bash
php tests/security-dast-real.php --zap=/opt/zap/ZAP_2.17.1/zap.sh
php tests/security-dast-real.php --zap=/opt/zap/ZAP_2.17.1/zap.sh --kcode=build/kcode.phar
```

Validated on 2026-12-09 with PHP 8.4.21 and OpenJDK 17.0.21 on Linux x86-64 and ZAP 2.17.1, through
the source launcher and the PHAR: 30 of 30 checks in each run, and every evidence, SARIF and
authorization file valid against its schema. Observed on these fixtures only: the five labeled
findings were reported in every run, and none of them on the safe application. That is not a measure
of detection in general. The measurements and the CI status are in
[Security regression and acceptance](SECURITY-REGRESSION.md#p33--authorized-application-scan).
