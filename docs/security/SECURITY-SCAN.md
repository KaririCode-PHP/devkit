# Unified security scan

[Handbook](../README.md) · [Policy and evidence](SECURITY-POLICY.md) · [CLI](../CLI.md#unified-security-scan)

`kcode security:scan` runs the security providers an owner configuration names, applies the owner
policy and reports one result: a readable summary, canonical evidence JSON and SARIF 2.1.0. The
command exists since 1.4.0. It does not replace `kcode security`,
`kcode secret:scan`, `kcode sbom` or [`kcode security:sca`](COMPOSER-PROVIDER.md).

Devkit does not download, install or update any of the tools. A scan reports what the tools find on
the files it names; a passing scan is not proof that the project is secure.

## Providers

| Provider id | Tool | Scans | Accepted releases | Validated with |
|---|---|---|---|---|
| `composer-audit` | Composer | `composer.lock` | stable 2.x from 2.8.0 | 2.8.12 and 2.11.3; ten releases from 2.8.0 through `security:sca` |
| `composer-audit-toolchain` | Composer | `.kcode/composer.lock` | stable 2.x from 2.8.0 | 2.8.12 and 2.11.3; ten releases from 2.8.0 through `security:sca` |
| `psalm-taint` | Psalm taint analysis | PHP files of the source directories | stable 6.x | 6.0.0 and 6.21.4 |
| `gitleaks` | Gitleaks | Project files outside `vendor/` and `.kcode/` | stable 8.x from 8.25.0 | 8.25.0 and 8.30.1 |
| `semgrep` | Semgrep with the eight PHP rules shipped with Devkit | PHP files of the source directories | stable 1.x from 1.188.0 | 1.188.0 |
| `semgrep-config` | Semgrep with the twelve configuration rules shipped with Devkit | `composer.json`, GitHub Actions workflows, Dockerfiles and PHP ini files of the project | stable 1.x from 1.188.0 | 1.188.0 |
| `opengrep` (since 1.13.0) | OpenGrep with the same eight PHP rules | PHP source files | 2.2.0 only | 2.2.0; differential corpus and known parser controls |
| `opengrep-config` (since 1.13.0) | OpenGrep with the same twelve configuration rules | same configuration files | 2.2.0 only | 2.2.0; differential corpus and known parser controls |

A release in the accepted range that is not listed as validated is accepted but untested: its report
is still checked strictly, so a changed format ends as an incomplete scan, not as a wrong result.
Semgrep 1.100.0 was tried and is not accepted: its parser stops at a typed class constant.

The source directories are the `source_dirs` of `devkit.php` or, without that key, the PSR-4 autoload
directories of `composer.json`.

Installation is the owner's task:

- **Composer** is the executable the project already uses.
- **Psalm** is part of the Devkit toolchain: `kcode init` installs it at `.kcode/vendor/vimeo/psalm/psalm`.
- **Gitleaks** and **Semgrep** are optional installs. Gitleaks is one static binary from its release
  page. Semgrep is a Python package; install a pinned release into its own virtual environment. This
  repository's CI installs Semgrep 1.188.0 from `tests/semgrep-pip.lock` with `pip --require-hashes`.
  One installation serves both Semgrep providers: each is configured with the same path and SHA-256.
- **OpenGrep** (since 1.13.0): the owner verifies the official executable provenance and pins the absolute path,
  release 2.2.0 and SHA-256 explicitly. Both rule providers use the same shipped rules. No implicit fallback occurs.
  The pinned binary is validated by `tests/security-opengrep-real.php`; CI verifies the upstream
  Sigstore signature and runs the differential proof against the hash-locked Semgrep installation.

## Requirements

- Linux, PHP 8.4 or newer, and a trusted project: Composer and Psalm read project files and Psalm loads
  the project autoloader.
- Every tool as a regular executable file at its canonical absolute path (no symbolic link in the
  path), not writable by group or others, with the SHA-256 the configuration states. For Psalm and
  Semgrep that file is the launcher script; the rest of the installation is not measured.
- `composer install` done in the project (Psalm needs `vendor/autoload.php`) and `kcode init` done
  when the toolchain lock is scanned.
- Network access to packagist.org for the two Composer providers. Psalm, Gitleaks and Semgrep run
  without network access.

## Owner documents

The configuration and the policy are two JSON files the project owner writes. Their SHA-256 digests
are command-line arguments and must come from somewhere the scanned change cannot alter, for example a
CI variable. A file that does not match its digest is refused.

Configuration ([schema](../schema/security-configuration-1.0.schema.json)):

```json
{
  "schema_version": "1.0",
  "required": ["composer-audit", "composer-audit-toolchain", "gitleaks", "psalm-taint", "semgrep", "semgrep-config"],
  "providers": [
    {"id": "composer-audit", "version": "2.11.3", "path": "/usr/local/bin/composer", "sha256": "<sha256>", "timeout_ms": 120000, "output_bytes": 4194304},
    {"id": "composer-audit-toolchain", "version": "2.11.3", "path": "/usr/local/bin/composer", "sha256": "<sha256>", "timeout_ms": 120000, "output_bytes": 4194304},
    {"id": "gitleaks", "version": "8.30.1", "path": "/opt/gitleaks/gitleaks", "sha256": "<sha256>", "timeout_ms": 120000, "output_bytes": 4194304},
    {"id": "psalm-taint", "version": "6.21.4", "path": "/srv/app/.kcode/vendor/vimeo/psalm/psalm", "sha256": "<sha256>", "timeout_ms": 300000, "output_bytes": 16777216},
    {"id": "semgrep", "version": "1.188.0", "path": "/opt/semgrep/bin/semgrep", "sha256": "<sha256>", "timeout_ms": 300000, "output_bytes": 16777216},
    {"id": "semgrep-config", "version": "1.188.0", "path": "/opt/semgrep/bin/semgrep", "sha256": "<sha256>", "timeout_ms": 300000, "output_bytes": 16777216}
  ]
}
```

`required` lists the providers that must complete. A provider that is configured but not required is
optional. `timeout_ms` is at most 300000 and `output_bytes` at most 16777216. The configuration may
hold a subset of supported providers for diagnostics. For a full §24.2 admission, the owner requires both
code and configuration checks (selecting the admitted engine for each), both dependency audits, Psalm
taint and Gitleaks, along with the separate fail-closed and secret-scan gates. A diagnostic pass is not
full admission. A returned finding marked ignored by OpenGrep is still evaluated by the policy.

### Owner-governed Composer transport

Since 1.13.0, [configuration 1.1](../schema/security-configuration-1.1.schema.json) extends the same
owner document by the required `composer_transport` field and changes `schema_version` to `1.1`.
Use `{"mode":"direct"}` for explicit direct transport, or
`{"mode":"proxy","endpoint":"https://proxy.example.invalid:443"}` for an explicit,
independently authorized proxy endpoint. The endpoint is illustrative; no network use is authorized by this example.
Only canonical lowercase DNS names, IPv4 or bracketed IPv6 addresses with explicit port numbers are accepted.
Credentials, paths, query strings, fragments and ambiguous endpoints are refused. No ambient proxy,
credential or TLS override is inherited. Only the two official Composer audit adapters receive the
owner-declared proxy configuration; all other providers remain isolated. Origin TLS verification is required.

The authenticated configuration digest binds transport to evidence. An unsuccessful audit or a
non-admissible report stays incomplete, and a previous run cannot be treated as evidence for a new candidate.
The independently approved transport is not itself a network authorization or a guarantee of reachable
advisories. See [ADR-036](../adr/ADR-036-owner-governed-composer-transport.md).

The CI-only `Composer Owner Transport Proof` job tests both official Composer audit providers
against the existing public reference locks. It compares actual direct and proxied advisory
identities, checks a permitted CONNECT tunnel per proxied run, and proves that a stopped proxy
yields incomplete evidence instead of falling back or reusing a previous clean report. The
maintainer-authorized GitHub-hosted runner provisions a distro-authenticated Squid package at
an exact observed version; its private disposable listener accepts CONNECT only to
`repo.packagist.org:443` and `packagist.org:443`. No default proxy service, credentials, TLS
interception, arbitrary relay or ambient network route is used. The artifact contains only
normalized statuses, advisory identities, counts and hashes, not raw tool or proxy logs.
The proof is not release admission, and connectivity failure remains blocking. No proxy is
installed or run on a developer machine by this test.


Policy ([schema](../schema/security-policy-1.0.schema.json)): the lowest severity that blocks, as these
exact bytes with no space and no final newline. A finding of unknown severity always blocks.

```bash
printf '%s' '{"minimum_blocking_severity":"high","schema_version":"1.0"}' > policy.json
```

## Usage

```bash
kcode --no-docker security:scan \
  --config=/etc/kcode/security.json --config-sha256="$CONFIG_SHA256" \
  --policy=/etc/kcode/policy.json --policy-sha256="$POLICY_SHA256" \
  --revision="$(git rev-parse HEAD)" \
  --source-sha256="$(git archive --format=tar HEAD | sha256sum | cut -d' ' -f1)" \
  --state=clean \
  --json=security-evidence.json --sarif=security.sarif
```

The first seven options are required. `--revision`, `--source-sha256` and `--state` (`clean` or
`dirty`) describe the source the evidence is bound to; Devkit records them as given and does not
measure them. Each option is given once, as `--name=value`. `kcode security:scan --help` lists them.

| Option | Effect |
|---|---|
| `--only=<id>[,<id>…]` | Run these configured providers only. A required provider that is left out makes the result incomplete (exit 2), so this is for working on one provider, not for a gate. |
| `--json=<file>` | Write the canonical evidence JSON. |
| `--sarif=<file>` | Write a SARIF 2.1.0 report. |

A report file is replaced in one step. Its directory must exist, and the target must not be a
directory or a symbolic link.

### Result

```text
Security scan of revision da81ca45d69c5c1aa9a7620f720856e97764325f (clean)
Policy: a finding of severity high or higher blocks; a finding of unknown severity always blocks.

  PROVIDER                   VERSION      STATUS       FINDINGS BLOCKING
  composer-audit             2.11.3       complete            0        0
  composer-audit-toolchain   2.11.3       complete            0        0
  gitleaks                   8.30.1       complete            0        0
  psalm-taint                6.21.4       complete            0        0
  semgrep                    1.188.0      complete            2        1

Findings: 2, of which 1 block
  BLOCK  semgrep: kcode.php.weak-password-hash in src/Account.php:11 (severity high, CWE-916)
  allow  semgrep: kcode.php.unserialize-without-allowed-classes in src/Account.php:16 (severity medium, CWE-502)

Result: failed. 1 finding(s) block.
Evidence SHA-256: f851f0348c86907604f8085b3dd91b0c8804e72b58050ba9ef479004db3e8bdb
```

| Exit | Meaning |
|---|---|
| 0 | Every required provider completed and no finding blocks. |
| 1 | Every selected provider completed and at least one finding blocks. |
| 2 | Incomplete or refused: a required provider is missing or left out, a provider did not complete, or the input is invalid. An incomplete result stays exit 2 even when findings block. |

A provider that did not complete has one of these statuses, with a fixed explanation under `Notes:`:

| Status | Cause |
|---|---|
| `unavailable` | The executable is missing, is not a protected canonical file, or its SHA-256 differs from the configuration. |
| `timeout` | The tool ran longer than `timeout_ms`. |
| `error` | The provider refused the project (see below), or the tool failed, or its output was malformed, partial or larger than `output_bytes`. |
| `not run` | The provider was left out by `--only`, or it is optional and its executable does not exist. |

An optional provider whose executable does not exist is left out with a note, and the scan can still
pass. Once the executable exists, the provider is held to the same rules as a required one: it has to
complete, and its findings count. Naming it in `--only` runs it in any case.

Everything the command prints or writes is fixed text or a normalized field: provider, rule, file,
line, package, severity, confidence, CWE and CVE. Tool messages, matched code, secrets, advisory titles
and exception text are never printed or stored.

### Evidence JSON

`--json` writes the canonical evidence of the run
([schema](../schema/security-evidence-1.0.schema.json)): the context, one report per provider that
ran, with its status and findings, and the policy decision with its reasons. `Evidence SHA-256` in the
summary is the SHA-256 of that file. Inside it, `configuration_sha256` and `policy_sha256` are digests of the
normalized owner documents, not the digests given on the command line. The evidence is not signed: its digest has to reach the consumer
through a channel that can be trusted.

### SARIF

`--sarif` writes SARIF 2.1.0 with one run per provider report. A result carries the rule id, a level
(`error` for unknown, critical and high severity, `warning` for medium, `note` for low and info), a
message built from the normalized fields, the location and `partialFingerprints.kcodeFinding/v1`. A
source finding points to the file and its start line under `%SRCROOT%`; a package finding names the
package as a logical location and, for the Composer providers, the lock file. A provider that did not
complete is a run with `executionSuccessful: false` and no result. The report holds no rule
descriptions and no code snippets.

## What each provider does

Suppression the scanned project controls is switched off where the tool allows it. Where the tool
does not, the provider refuses the project (`error`, with the reason under `Notes:`).

### Composer (`composer-audit`, `composer-audit-toolchain`)

Both are the [Composer security provider](COMPOSER-PROVIDER.md): the first audits `composer.lock`, the
second `.kcode/composer.lock`, and each reports under its own id so project and toolchain findings
never merge. A missing lock is an `error`, never a pass.

### Psalm taint analysis (`psalm-taint`)

Psalm runs as `psalm --taint-analysis --config=<generated> --output-format=json --no-progress
--no-cache` in the project root. The generated configuration lists the source directories and enables
the `dom`, `mysqli`, `pdo` and `simplexml` stubs, which declare the SQL and XML sinks. The project's
own `psalm.xml`, its baseline, its issue handlers and its plugins are not used.

A finding is a Psalm issue whose type starts with `Tainted` (`TaintedSql`, `TaintedHtml`,
`TaintedShell`, …) at the file and line of the sink. Psalm grades no security severity, so every
finding has severity `unknown` and blocks.

The provider refuses when:

- a source directory is missing, is a symbolic link, cannot be read, or has a name that starts with
  `-` or uses a character outside `A-Z a-z 0-9 . _ + @ -`;
- the source directories hold no PHP file, or more than 20,000;
- `vendor/autoload.php` is missing;
- a PHP file has a syntax error, because Psalm skips such a file without notice in taint mode;
- a comment holds `@psalm-suppress` with a `Tainted…` issue or `all`.

### Gitleaks (`gitleaks`)

Gitleaks runs as `gitleaks dir … --redact=100 --ignore-gitleaks-allow --config=<generated> .` in the
project root. The generated configuration extends the default rules of the pinned release and leaves
out `vendor/` and `.kcode/`. It also keeps `generic-api-key` off the recipe digests of `kariricode.lock`:
a line of a file of that name that maps a relative path with a `/` to exactly 64 lowercase
hexadecimal digits. Any other value in that file, and the same line in any other file, is still reported, and
every other rule still applies to that line ([ADR-032](../adr/ADR-032-recipe-digests-are-not-generic-api-keys.md)). The scan covers the files in the project directory: not the Git history,
not archives, not what a symbolic link points to. Gitleaks itself leaves out some paths, among them
`.git/` and `node_modules/`.

A finding is a rule id (`github-pat`, `aws-access-token`, `private-key`, `generic-api-key`, …) with
file and line. Gitleaks grades no severity, so every finding has severity `unknown` and blocks. The
secret is redacted by Gitleaks itself, and a report with an unredacted secret is rejected whole. So
is a report with a finding whose `SymlinkFile` is not empty, as Gitleaks writes it for a file it
reached through a link, or is missing or null (since 1.5.0).

- A `gitleaks:allow` comment does not hide a finding.
- A project with a `.gitleaksignore` in its root is refused: Gitleaks always applies that file.
- A file or directory Gitleaks could not read makes the scan an `error`, not a clean result.

### Semgrep (`semgrep`)

Semgrep runs as `semgrep scan --json --quiet --error --metrics=off --disable-version-check
--no-rewrite-rule-ids --disable-nosem --no-git-ignore --max-target-bytes=0 --config=<rules> <files>`
in the project root, with the rules shipped with Devkit and nothing else: no registry, no metrics, no
version check. Every PHP file of the source directories is named on the command line, so a
`.semgrepignore`, a `.gitignore` and Semgrep's default ignore patterns (`tests/`, `vendor/`, …) do not
apply. A `nosemgrep` comment does not hide a finding.

| Rule | Severity | CWE |
|---|---|---|
| `kcode.php.tls-verification-disabled` | high | CWE-295 |
| `kcode.php.eval-of-dynamic-code` | high | CWE-95 |
| `kcode.php.weak-password-hash` | high | CWE-916 |
| `kcode.php.xml-external-entities-enabled` | high | CWE-611 |
| `kcode.php.unserialize-without-allowed-classes` | medium | CWE-502 |
| `kcode.php.predictable-token` | medium | CWE-338 |
| `kcode.php.ecb-cipher-mode` | medium | CWE-327 |
| `kcode.php.sql-built-by-concatenation` | medium | CWE-89 |

Rule ids are stable: a finding keeps its identity across releases unless the code it points to moves.

`kcode.php.weak-password-hash` leaves out one use of `sha1()` (since 1.15.0), the query of the Pwned Passwords
range API in this form: `$hash = strtoupper(sha1($password));` as a statement of its own, in a class with a
constant that holds exactly `https://api.pwnedpasswords.com/range/`, and with a later `substr($hash, 0, 5)`.
Every other form is treated as before ([ADR-043](../adr/ADR-043-pwned-passwords-range-query.md)). Two conditions
are new (since 2.1.0, [ADR-052](../adr/ADR-052-scanner-rules-read-the-backslash-and-the-digest.md)):

- `$password` is the password alone, not a salted one or the result of a function.
- No later statement of the same block uses `$hash` for anything but `substr($hash, 0, 5)`, `substr($hash, 5)`, a
  comparison with a concatenation such as `$prefix . $rest`, `unset()` or `sodium_memzero()`. A method that also
  stores or returns the digest, or compares it with a stored one, is reported. So is a use that ADR-052 lists as a
  known false alarm.

The rules read a native function or constant with a leading backslash, such as `\md5($password)`, like one without
it. Up to 2.0.0 `semgrep` did not, and `opengrep` did.

The provider refuses the same source directories as Psalm, and also a file list whose names add up to
more than 1,000,000 bytes. The scan is an `error` when Semgrep reports a version other than the pinned
one, any error (including a file it could not parse), a skipped rule, a `skipped_rules` that is null
or no list (since 1.5.0), or a scanned-file list that misses a source file.

### Semgrep configuration rules (`semgrep-config`)

The same Semgrep executable, configured as a second provider, checks configuration files with twelve
rules shipped with Devkit. It runs as the `semgrep` provider does, with its own rules file and with
`--scan-unknown-extensions`, because a file such as `Dockerfile.prod` is known by its name and not by
an extension. Every file it reads is named on the command line:

| Files, relative to the project root | Rules |
|---|---|
| `composer.json` in the root | Composer |
| `.github/workflows/*.yml` and `*.yaml` | GitHub Actions |
| `Dockerfile`, `Dockerfile.*`, `dockerfile`, `*.dockerfile`, `*.Dockerfile`, `Containerfile` and `Containerfile.*` in any directory | Dockerfile |
| `*.ini` in any directory | PHP ini |

Directories named `vendor`, `node_modules`, `.git` and `.kcode` are left out wherever they are, and
symbolic links are not followed. Every project has a `composer.json`, so the provider applies to every
project. It needs no Docker, no container engine and no network access.

| Rule | Reports | Severity | CWE |
|---|---|---|---|
| `kcode.config.github-actions.untrusted-context-in-run` | A `run` step that expands, inside the shell command, a value an outside contributor controls: the title, body, branch or label of a pull request, issue and comment text, a commit message or author, a page name. Pass the value through `env:` and use the shell variable. | high | CWE-78 |
| `kcode.config.github-actions.pull-request-target-checkout` | A workflow triggered by `pull_request_target` whose `actions/checkout` step takes the head of the pull request: that code then runs with the token and the secrets of the base repository. Use `pull_request`, or do not check out and run the head. | high | CWE-829 |
| `kcode.config.github-actions.action-not-pinned` | An action or reusable workflow of another owner referenced by a tag or a branch. Reference the full commit SHA. | medium | CWE-829 |
| `kcode.config.github-actions.write-all-permissions` | `permissions: write-all` on a workflow or a job. Grant the scopes the job needs. | medium | CWE-250 |
| `kcode.config.dockerfile.remote-script-piped-to-interpreter` | A `RUN` instruction that pipes a `curl` or `wget` download into a shell or into `php`. Download to a file, check its digest, then run it. | high | CWE-494 |
| `kcode.config.dockerfile.base-image-untagged-or-latest` | A `FROM` image without tag and digest, or with the tag `latest`. Name a version, or a digest. | medium | CWE-829 |
| `kcode.config.dockerfile.last-user-is-root` | A last `USER` instruction that sets `root` or `0`. End with an unprivileged user. | medium | CWE-250 |
| `kcode.config.php-ini.allow-url-include-enabled` | `allow_url_include` switched on. | high | CWE-98 |
| `kcode.config.php-ini.session-id-in-url` | `session.use_only_cookies` switched off, or `session.use_trans_sid` switched on. | medium | CWE-384 |
| `kcode.config.php-ini.display-errors-enabled` | `display_errors` switched on, also as `stdout` or `stderr`. Expected in a development ini file, hence low. | low | CWE-209 |
| `kcode.config.composer.insecure-transport` | `"secure-http": false` or `"disable-tls": true` in the root `composer.json`. | high | CWE-319 |
| `kcode.config.composer.all-plugins-allowed` | `"allow-plugins": true` in the root `composer.json`. List the plugins the project trusts. | medium | CWE-829 |

A finding has the category `configuration` and points to the file and to the line where the match
starts: the `run`, `uses` or `permissions` key, the `FROM`, `RUN` or `USER` instruction, the directive,
the manifest key. Rule ids are stable.

The rules were written for Devkit; none is copied from the Semgrep registry. None repeats another
provider: a secret in a configuration file is left to `gitleaks`, a vulnerable package to the Composer
providers and PHP source to `psalm-taint` and `semgrep`.

The provider refuses the project when a configuration file has a name with a character outside
`A-Z a-z 0-9 . _ + @ -` or a path that starts with a hyphen, when a directory cannot be read, and when
the project holds more than 20,000 configuration files or more than 1,000,000 bytes of their names.
The scan is an `error` when Semgrep cannot read a workflow as YAML or a Dockerfile as a whole, and when
its report does not list every named file as scanned. An ini file has no such state: it is read line by
line, whatever else it holds. A `composer.json` that is not valid JSON stops `kcode` before any
provider runs.

Not covered:

- CI systems other than GitHub Actions, Docker Compose files, Kubernetes manifests, web server
  configuration, `.env` files, `.htaccess` and PHP-FPM pool files.
- In a workflow: the `script` input of an action such as `actions/github-script`; an untrusted value
  that reaches the shell through an output or an environment file; an action GitHub publishes
  (`actions/*`, `github/*`) and a container image (`docker://`), which may be referenced by a tag.
- In a Dockerfile: an image named by a build argument; a download whose address holds `&`, `;` or `|`;
  a script that is downloaded and run in separate steps; a Dockerfile without any `USER` instruction,
  where the user of the base image applies.
- In an ini file: a value taken from the environment (`${VAR}`), and settings made with `ini_set()` or
  on the command line. Every `*.ini` file is read, so an application ini file that uses the name of a
  PHP directive is reported too.
- A `composer.json` other than the one in the project root.

The comparison expression `${{ github.event.pull_request.head.label != 'main' }}` in a `run` step is
reported although it expands to `true` or `false`: the rule reads names, not types.

## How the tools are run

Each tool is started directly, without a shell, in the project root, with a time limit and an output
limit. Its environment is exactly `PATH` (a private directory that holds `php`, the PHP that runs
`kcode`, then `/usr/bin:/bin`), `HOME` and `COMPOSER_HOME` (private directories) and
`COMPOSER_ROOT_VERSION=1.0.0`. Nothing is inherited, so no credential, token or proxy setting reaches a
tool. The private directories live in a workspace under the system temporary directory, readable by
the user only, and are removed when the command ends.

The command runs on the host only: with `--docker`, or when `devkit.php` enables Docker and
`--no-docker` is not given, it stops with exit 2.

## CI example (opt-in)

A small job for a project that already runs `kcode` in CI. It assumes the tools were installed at the
paths the configuration names, each download checked against a pinned SHA-256, and that the two
digests are repository variables. The scan is not part of `kcode quality`; nothing runs it implicitly.

```yaml
  security-scan:
    runs-on: ubuntu-24.04
    permissions:
      contents: read
    steps:
      # checkout, PHP, composer install, kcode init and the pinned tool installs come first
      - name: Security scan
        env:
          CONFIG_SHA256: ${{ vars.KCODE_SECURITY_CONFIG_SHA256 }}
          POLICY_SHA256: ${{ vars.KCODE_SECURITY_POLICY_SHA256 }}
        run: |
          kcode --no-docker security:scan \
            --config=.github/security/configuration.json --config-sha256="$CONFIG_SHA256" \
            --policy=.github/security/policy.json --policy-sha256="$POLICY_SHA256" \
            --revision="$GITHUB_SHA" \
            --source-sha256="$(git archive --format=tar HEAD | sha256sum | cut -d' ' -f1)" \
            --state=clean \
            --json="$RUNNER_TEMP/security-evidence.json" --sarif="$RUNNER_TEMP/security.sarif"
```

A change to either file without a matching change of the variable is refused with exit 2, so a pull
request cannot loosen the gate by editing them. The `build-phar` job of this repository's
[CI workflow](../../.github/workflows/ci.yml) shows a working installation of pinned Gitleaks and
Semgrep.

## Limitations

- **Taint analysis.** Observed with Psalm 6.0.0 and 6.21.4: `$_SERVER`, `php://input`, database
  reads, `$_SESSION`, `getenv()` and request objects without taint annotations are not sources; a
  tainted argument is not followed into a closure; `mail()` is not a sink. A tainted path into a
  function or method sink is not reported when a shorter path with the same taint already reaches
  that sink, so fixing one finding can reveal another. `@psalm-taint-escape` annotations in the
  source are trusted. No framework plugin is loaded. On the probes of the
  [PHP security research](../research/PHP-SECURITY-RESEARCH.md#p41--baseline-and-gap), Psalm 6.21.4 also misses
  what a `foreach` by reference writes into its array, a reference bound on one of two branches, a
  value written through a by-reference parameter, and a variable or a property named at run time.
- **Secrets.** Detection is what the default Gitleaks rules match: a low-entropy password and a
  credential split across string literals are missed. A project that keeps a `.gitleaksignore`, or
  secret-shaped test fixtures, cannot pass this provider; there is no baseline or exception mechanism.
- **Semgrep rules.** They are syntactic and read one file at a time: a value built in another
  function or file is not followed. The labeled false alarms and misses are in the
  [regression corpus](../../tests/Fixtures/security-corpus/README.md).
- **Configuration rules.** They read one file at a time and know the twelve patterns listed
  above: a clean result says that none of them was found, not that the configuration is safe. There
  is no exception list: a project that keeps a deliberately unsafe Dockerfile or workflow under one
  of the scanned names gets its findings on every run. The labeled false alarm and misses are in the
  [regression corpus](../../tests/Fixtures/security-corpus/README.md).
- **Scope.** `psalm-taint` and `semgrep` scan the source directories only, not tests, scripts or
  templates outside them. `semgrep-config` reads the configuration files named above and nothing else.
- **Pins.** The SHA-256 covers one file per tool, checked just before it starts. It does not
  authenticate the publisher, does not cover the libraries behind a launcher, and does not protect
  against a change between the check and the start. The tools are not sandboxed.
- **Versions.** The configured version is a label the tool is not asked to confirm, except for
  Semgrep, whose report states its version. For Composer the label selects how the exit status is read.
- **Environment.** No proxy setting is passed on, so behind a mandatory proxy the Composer providers
  end as `error`.
- **Container.** The command does not run through the Devkit container.

## Validation

```bash
php bin/kcode test --filter='SecurityScanCommandTest|SecurityReportTest|PsalmTaintAdapterTest|GitleaksAdapterTest|SemgrepAdapterTest|SourceScopeTest|ConfigurationScopeTest'
php tests/security-scan-real.php --composer=<file> --psalm=<file> --gitleaks=<file> --semgrep=<file>
php tests/security-scan-real.php --composer=<file> --psalm=<file> --gitleaks=<file> --semgrep=<file> --kcode=build/kcode.phar
```

The PHPUnit tests use stand-in executables and cover the command contract. The second script runs the
real tools on a labeled corpus; its checks, the measured detection table and the timings are in
[Security regression and acceptance](SECURITY-REGRESSION.md).

References: [Psalm security analysis](https://psalm.dev/docs/security_analysis/),
[Gitleaks](https://github.com/gitleaks/gitleaks),
[Semgrep CLI reference](https://semgrep.dev/docs/cli-reference),
[SARIF 2.1.0](https://docs.oasis-open.org/sarif/sarif/v2.1.0/sarif-v2.1.0.html).
