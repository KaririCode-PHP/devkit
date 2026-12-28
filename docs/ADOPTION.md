# Adopt KaririCode Devkit

[Handbook](README.md)

## New or existing Composer library

Create a clean branch and confirm PSR-4 mappings, source and test directories. For example:

```json
{
  "name": "example/library",
  "require": {"php": "^8.4"},
  "autoload": {"psr-4": {"Example\\Library\\": "src/"}},
  "autoload-dev": {"psr-4": {"Example\\Library\\Tests\\": "tests/"}}
}
```

Create meaningful tests, install project dependencies, run `kcode init --config`, review the overrides in `devkit.php` and the `.gitignore` entry, then run `kcode init --lock` and `kcode quality`. Verify that the expected tests actually execute. Keep intentional root configs with `'root_configs' => true` in `devkit.php`.

## Migration workflow

```mermaid
flowchart TD
    A["Clean migration branch"] --> B["Preview migration"]
    B --> C{"Proposed changes safe?"}
    C -->|No| D["Adjust manually"]
    D --> B
    C -->|Yes| E["Apply reviewed migration"]
    E --> F["Review both dependency graphs"]
    F --> G["Run existing and new gates"]
    G --> H{"Equivalent evidence?"}
    H -->|No| D
    H -->|Yes| I["Commit reviewed migration"]
```

## `kcode migrate`

Takes a component to "source plus kcode". Presents a full report before changing anything.

```bash
kcode migrate                   # Interactive (default)
kcode migrate --dry-run         # Report only
kcode migrate --no-interaction  # Apply everything (CI)
kcode migrate --keep-configs    # Keep root tool configs (Specification §31)
```

| Category | Items | Action |
|---|---|---|
| Docker scaffolding | `.docker/`, `docker/`, `docker-compose.y(a)ml`, `docker-compose.override.y(a)ml`, `compose.y(a)ml`, `Dockerfile`, `.dockerignore`, the legacy `.env.example` and Docker `Makefile` | Removed (`kcode up` replaces them) |
| QA tools in `require-dev` | PHPUnit, PHPStan (+ extensions), PHP-CS-Fixer, Rector, Psalm (+ PHPUnit plugin) | Removed. The five tools are installed into `.kcode/vendor/`; the PHPStan extensions and the Psalm plugin are not |
| Superseded QA tools | PHP_CodeSniffer, PHP Insights, Security Checker, PHPMD, phpcpd, ECS | Removed |
| Test-support libraries | Mockery, Infection, ParaTest, prophecy-phpunit, bypass-finals | Moved to `devkit.php` → `tools` |
| Root configs | `phpunit.xml(.dist)`, `phpstan.neon(.dist)`, `.php-cs-fixer(.dist).php`, `rector.php`, `psalm.xml(.dist)` | Removed, or kept with `--keep-configs` (which enables `root_configs`) |
| Superseded configs | `phpcs.xml(.dist)`, `.phpcs.xml(.dist)`, `phpinsights.php`, `phpmd.xml(.dist)`, `ecs.php` | Removed, also with `--keep-configs` |
| Caches | `.phpunit.cache`, `.phpunit.result.cache`, `.phpstan`, `.php-cs-fixer.cache`, `.psalm`, `.phpcs-cache`, `coverage-report-html/` | Removed |
| Composer scripts | Calls to `phpunit`, `phpstan`, `psalm`, `phpinsights`, `php-cs-fixer`, `phpcs`, `phpcbf`, `rector`, `security-checker`, `infection` and `paratest` | Rewritten to `kcode` commands |

`.env.example` and `Makefile` are removed only when they match the legacy Docker templates. `composer.json` keeps its indentation, and `"require-dev": {}` stays an object. The generated PHPStan and Psalm configurations load no extension and no plugin, so the rules of a removed add-on no longer apply after the migration: read the report of `kcode migrate --dry-run` first. When `devkit.php` already has a `tools` key that does not list all of the test-support libraries, `kcode migrate` leaves that file and those `require-dev` entries unchanged and prints the lines to add.

Do not remove application sidecars, fixtures or test-support libraries without checking consumers. `--keep-configs` keeps supported root tool configs, not every obsolete file. Reconcile `composer.lock` with a deliberate update, avoiding unrelated changes. Review scripts and autoloading.

For the shared quality tools introduced in 1.3.0, follow the [release sequencing](quality/shared-quality-migration.md#release-sequencing) of the consumer migration: replace working scripts only after parity checks with a pinned, verified release.

## Independent adoption

Devkit is not a KaririCode Framework runtime dependency and does not require
its packages, repository layout, documentation site or namespace. Symfony and
Laravel applications, independent Composer libraries and private PHP
applications adopt it with their own configuration. Framework-specific
extensions and tool compatibility remain the consuming project's to validate.

```mermaid
flowchart TD
    subgraph Consumers["Independent PHP projects"]
        A["Symfony application"]
        B["Laravel application"]
        C["Independent Composer library"]
        D["KaririCode component"]
    end
    A --> E["kcode CLI"]
    B --> E
    C --> E
    D --> E
    E --> F["Project detection"]
    F --> P{"Adopted project?"}
    P -->|"No"| H["Explicit kcode init"]
    H --> G["Project-owned configuration"]
    P -->|"Yes"| G
    G --> I["Generic or KaririCode quality profile"]
    I --> J["Generated .kcode + pinned toolchain"]
    J --> K["Host execution"]
    J --> L["Optional Docker execution"]
    K --> M["Reports and exit codes"]
    L --> M
    M --> N["Consumer-owned quality and release gates"]
```

Symfony, Laravel and other Composer projects use the same adoption mechanism. Review framework-specific test bootstraps, extensions, dependencies and root configs before replacing existing tools. Choose `'quality_profile' => 'generic'` for neutral defaults or `'quality_profile' => 'kariricode'` for the historical policy, and explicitly set `auto_provision` where needed: [quality profiles](CONFIGURATION.md#quality-profiles) describes what each setting changes. A committed `devkit.lock` enables provisioning on a fresh checkout. Do not assume that an application can drop its QA dependencies without compatibility tests.

## Unified assurance workflow

[`kcode assure`](CLI.md#unified-assurance-run) runs the checks a project already runs with
Devkit and gives one result. It needs no configuration of its own: when `kcode cs:fix --check`,
`kcode analyse`, `kcode test` and `kcode security` pass with the default toolchain installed, the
`standard` profile passes.

1. Install the project and provision the tools: `composer install`, then `kcode init`. Commit
   `devkit.lock` (`kcode init --lock`) when every environment has to run the same tool versions.
2. Run the four commands above once on their own and fix what they report.
3. Read the plan with `kcode assure --plan` and `kcode assure --profile=fast --plan`. When the project
   needs other controls or arguments, set them under `assurance` in `devkit.php` and commit that file:
   see [assurance profiles](CONFIGURATION.md#assurance-profiles).
4. Use `kcode assure --profile=fast` while working and `kcode assure` before a push.
5. In CI, run it with `--evidence` for the commit under test and keep the directory and the printed
   digest: see [CI](CI.md#unified-assurance-run-in-ci).
6. Optionally give the run the owner documents of the [security scan](security/SECURITY-SCAN.md)
   with the four `--security` options, together with the declared source (`--revision`,
   `--source-sha256`, `--state`). The `security-scan` control then runs instead of being shown as
   unavailable. Make it required in `devkit.php` once every environment has those documents.

| Tool | Needed for | Provided by |
|---|---|---|
| PHP 8.4 or newer | Every command | You |
| Composer 2 on the `PATH` | `kcode init` and the `dependencies` control | You |
| The `kcode` launcher | Every command | You; verify the checksum of the PHAR |
| PHP-CS-Fixer, PHPStan, Psalm, PHPUnit | `style`, `static-analysis`, `tests` | `kcode init` |
| nikic/php-parser | `performance` | `kcode init`, as a dependency of PHPUnit and Psalm |
| Git (optional) | Measuring the source for `--evidence`; `docs:export --provenance` | You |
| Docker with Compose v2 (optional) | `--docker` | You |
| Infection (optional) | `mutation` | `tools` in `devkit.php` |
| Owner configuration and policy with pinned executables (optional) | `security-scan` | You; Composer for the dependency audits, Gitleaks and Semgrep when the configuration names them |
| A JSON Schema validator (optional) | Checking `assurance.json` against its schema | You |

The workflow was validated on two reference projects kept in this repository as archives: a
standalone Composer library without dependencies (`tests/Fixtures/consumers/library.txtar`) and a
Symfony 7.4 application with a kernel, a controller and a route
(`tests/Fixtures/consumers/symfony-app.txtar`). `tests/assurance-consumer-real.php` installs each one
and takes it through installation, the commands on their own, both profiles, the evidence export with
a security scan, its verification, real findings and a policy of the project, through the source
launcher and the PHAR on the host, and through the Devkit container with the PHAR. The checks, the
tool versions and the measured times are in the
[validation record](security/SECURITY-REGRESSION.md#p5--unified-assurance-run-and-consumer-acceptance).

### Limits and unsupported environments

Limits of the workflow:

- A control is judged by the exit status of its command. `assure` reads no finding from what a tool
  prints, so a command that ends with exit 0 passes here as it passes on its own. The one exception
  concerns reports: `performance`, `architecture` and `documentation` must print valid JSON, and with `--evidence`
  every report of a control that completed must be written, or the control ends as `error`.
- The revision, the source digest and the state of a summary are declared by the caller, and its
  digests are consistency checks, not signatures: see
  [what the summary establishes](EVIDENCE.md#what-the-summary-establishes).
- There are two profiles. A project selects anything else in `devkit.php`; there is no shared or
  organization-wide policy.
- The controls run one after another, on the Composer project of the working directory. A repository
  with several Composer projects needs one run for each.
- `assure` never starts `security:image` or `security:dast`; run those opt-in commands on their own.
- With Composer 2.10 or newer, `composer audit` ends with exit 1 and `No installed packages found`
  for a project whose `composer.json` states a requirement and that has no package, for example a
  library that requires only `php`. `kcode security` and the `dependencies` control fail there, and
  the `composer-audit` provider of the security scan is incomplete. Composer 2.8 and 2.9 end with
  exit 0. This was observed with Composer 2.9.0, 2.10.0 and 2.11.3 on 2026-12-09: see the
  [limitations of the Composer provider](security/COMPOSER-PROVIDER.md#limitations). Remove the
  control in `devkit.php` until the project requires a package, as the reference library does:
  `'assurance' => ['profiles' => ['standard' => ['dependencies' => false]]]`.

Environments:

- PHP below 8.4 is not supported by Devkit.
- `security-scan` needs a trusted Linux host and never runs through the Devkit container. On another
  system, leave out the `--security` options so that the control stays unavailable; with them it
  does not complete, and the run is incomplete.
- `architecture`, `documentation` and `security-scan` run on the host also with `--docker`, so the
  host needs PHP in that mode as well. The first `--docker` use builds the Devkit image, which takes
  minutes; later runs reuse it.
- The workflow was validated on Linux x86-64 with PHP 8.4 and with Docker and Compose v2. It was not
  validated on macOS or Windows, with another container CLI, or with a framework other than Symfony.
