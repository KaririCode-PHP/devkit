# KaririCode Devkit

[![CI](https://github.com/KaririCode-PHP/devkit/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/devkit/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/devkit)](https://packagist.org/packages/kariricode/devkit)
[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)

Provisions PHPUnit, PHPStan, Psalm, PHP-CS-Fixer and Rector into each project's .kcode/ and runs them through one CLI.

A PHP project that checks its style, types and tests carries QA packages in
`require-dev`, a configuration file for each tool and often Docker files, and
each repository maintains its own copy of that setup. `kcode` takes the setup
over: it installs the tools with Composer in a directory of their own, writes
their configuration from `composer.json`, and runs them on the host or in a
generated PHP container, with the same commands and exit statuses on a
workstation and in CI.

Use it to give a new library its first quality gate, to replace the QA setup
of an existing application, to hold many repositories to the same checks, to
add complexity, performance, secret and dependency checks to a pipeline, or to
let an AI agent run the safe ones. It works on a Composer project of any
vendor, and needs no framework, KaririCode's included, and no running service:
Docker is optional.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Configuration](#configuration)
- [Limits](#limits)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

You describe a project once, in its `composer.json` and, where the defaults do
not fit, in `devkit.php`. `kcode` derives the rest from those files and writes
it to `.kcode/`, a directory you never commit.

```mermaid
flowchart LR
    A["PHP project"] --> K["kcode"]
    C["composer.json + devkit.php + devkit.lock"] --> K
    K --> D["Generated .kcode"]
    D --> T["Composer tools"]
    D --> F["Tool configs"]
    D --> X["Docker definition"]
    T --> E{"Execution mode"}
    F --> E
    E -->|Host| H["Local PHP"]
    E -->|Docker| I["PHP container"]
    X --> I
    H --> R["Reports and exit codes"]
    I --> R
```

What it is for, and what serves each use:

- **Start a library with a gate.** `kcode init` prepares the project and
  `kcode quality` checks it. Every tool runs even when an earlier one fails, so
  one run reports all there is to correct.
- **Take over the setup of an application.** `kcode migrate` lists the QA
  packages, tool configurations and Docker files it would replace, and changes
  nothing before you accept. A configuration you want to keep stays in charge
  with `root_configs`.
- **Hold many repositories to the same checks.** The commands are the same
  everywhere, `devkit.lock` fixes the tool versions for every workstation and
  for CI, and container mode runs them on the PHP version, extensions and
  settings that `devkit.php` names.
- **Deepen a pipeline step by step.** Complexity, quadratic loops, instruction
  counts, mutation testing, secrets, dependencies, container images and a
  running application have commands of their own, which the daily gate leaves
  out.
- **Keep evidence for another job.** Reports come as JSON and SARIF, and
  `kcode assure` joins the controls you select in one decision whose summary a
  later job can verify.
- **Let an agent check its own change.** `kcode mcp` serves the checks and
  reports that suit an agent and change no source file, and `--json` gives any
  tool one document to read.

`kcode` works with Composer, with Docker Compose when you want a container, with
any CI that reads an exit status, and with MCP clients. The project keeps the
rest: its tests, thresholds, baselines and release criteria, and the
installation of the optional tools that the performance and security commands
run. The PHAR is a launcher and holds no QA tool: Composer installs the tools
into `.kcode/vendor`, apart from the project's dependencies.

## Features

| You need to | `kcode` | Commands |
|---|---|---|
| Set up the toolchain | Installs PHPUnit 12, PHPStan 2, Psalm 6, PHP-CS-Fixer 3 and Rector 2, writes their [configuration](docs/CONFIGURATION.md), and adds the packages you list, such as Infection | `init`, `init --config`, `init --lock`, `clean` |
| Replace an existing setup | Lists the QA packages, tool configurations, Composer scripts and Docker files it takes over, then [removes or rewrites them](docs/ADOPTION.md#migration-workflow) | `migrate --dry-run`, `migrate` |
| Gate every change | Runs the style check, PHPStan, Psalm and PHPUnit as [one result](docs/CLI.md#toolchain-and-quality), or each on its own | `quality`, `cs:fix --check`, `analyse`, `test --coverage` |
| Apply corrections | Rewrites the style, and [previews refactorings](docs/CLI.md#toolchain-and-quality) until you ask for them | `cs:fix`, `rector`, `rector --fix`, `format` |
| Use the same PHP everywhere | Generates a [container](docs/DOCKER.md) with your PHP version, extensions, settings and services such as Redis | `up`, `ps`, `logs`, `exec`, `shell`, `down`, `--docker` |
| Keep the code simple and fast | Holds methods to [complexity budgets](docs/EVIDENCE.md), reports loops whose cost grows with the square of their array, counts the instructions of your benchmarks [against a baseline](docs/CLI.md#performance), and samples the stack of a script | `complexity`, `perf:audit`, `perf:cachegrind`, `perf:profile` |
| Know the dependencies and secrets | Reads the advisories, looks for credential patterns, writes a CycloneDX [SBOM](docs/security/SUPPLY-CHAIN.md) and lists licenses by scope | `security`, `secret:scan`, `sbom`, `security:dependencies` |
| Gate security under your own policy | Runs Composer audit, Psalm taint analysis, Gitleaks, Semgrep or OpenGrep in [one scan](docs/security/SECURITY-SCAN.md), and Trivy and OWASP ZAP [on request](docs/security/ADVANCED-CHECKS.md), each pinned by its SHA-256 | `security:scan`, `security:sca`, `security:image`, `security:dast` |
| Admit a release | Decides on an artifact from its checksum, build provenance, scan evidence and SBOM: see [release admission](docs/CLI.md#release-admission) | `security:release` |
| Take one decision over several controls | Runs the controls of a [profile](docs/CLI.md#unified-assurance-run), records a summary and verifies it later | `assure --plan`, `assure`, `assure --verify` |
| Judge the tests themselves | Runs Infection and relates its [mutation report](docs/MUTATION.md) to the coverage and the duration of each test | `run infection`, `coverage:evidence`, `evidence` |
| Keep the documentation true | Checks links, runs the PHP examples, maps the declarations and [exports](docs/DOCUMENTATION.md) versioned knowledge for a portal | `docs:lint`, `docs:examples:run`, `docs:architecture`, `docs:export` |
| Serve tools and AI agents | Prints results as JSON, and offers the safe commands as an [Agent Skill and an MCP server](docs/AI-AGENTS.md) | `--json`, `agent:skill`, `mcp` |
| Verify a KaririCode component | Checks its declarations and its committed gate against the [bundled Specification](docs/CLI.md#specification-conformance), and that each `ConfigProvider` agrees with itself, which `quality` checks too | `spec:check`, `config:providers` |

`kcode --help` lists the commands, and [Commands by goal](docs/CLI.md#commands-by-goal)
finds one from the task at hand. Four distinctions matter when you plan a
pipeline:

- **Installed, or only run.** `kcode init` installs the five tools of the first
  row, and Infection when you list it. Everything else is yours to install:
  Docker, Valgrind, Excimer, Python, and the pinned executables of the security
  commands.
- **Three gates, three questions.** `quality` asks whether a change passes the
  style check, the analysis and the tests. `assure` asks whether the controls
  you selected passed. `security:scan` asks whether a finding blocks under the
  policy of the project's owner.
- **Two rule sets.** The `generic` profile, the default, applies PSR-12 and
  Rector's code-quality set. The `kariricode` profile, the default of
  `kariricode/*` packages, adds stricter formatting, the PHP 8.4 migration rules
  and a wider Rector set, and leaves `src/Contract` out of PHPStan.
- **Stable, or experimental.** Three commands work today and may change in any
  release, so the [compatibility promise](#compatibility) leaves them out:
  [`adoption:review`](docs/ADOPTION-REVIEW.md) prints an adoption exercise for a
  README and checks its record, [`evidence mutation-orchestrator`](docs/mutation-orchestration.md)
  compares a sharded mutation run with a full one, and
  [`evidence architecture-policy-check`](docs/spec/EXPERIMENT-ARCHITECTURE-PREFLIGHT.md)
  checks an architecture policy against its catalog. The 4.12.0 profile (unreleased)
  requires 24, 36 or 45 obligations for Core, Reactive or Full runtime plans.

## Requirements

- PHP 8.4 or later on the host, in container mode too
- Composer 2
- Network access when `kcode init` installs the toolchain
- Docker with Compose v2, only for the container mode
- Python 3.10 or later on the host, only for `kcode evidence`
- Valgrind where PHP runs, only for `kcode perf:cachegrind`
- The Excimer extension on the host, only for `kcode perf:profile`

The security scans (`security:sca`, `security:scan`, `security:image`,
`security:dast`) and the release admission also need a trusted Linux host and
the pinned executables their guides name; Devkit does not install them.

The Composer package requires `kariricode/contract`, a package of interfaces.
The PHAR carries the few it uses.

## Installation

Download the release PHAR and its checksum, and install the PHAR only when the
checksum matches (Linux and WSL2):

```bash
curl -fsSLo kcode.phar https://github.com/KaririCode-PHP/devkit/releases/download/v1.16.1/kcode.phar
curl -fsSLo kcode.phar.sha256 https://github.com/KaririCode-PHP/devkit/releases/download/v1.16.1/kcode.phar.sha256
sha256sum -c kcode.phar.sha256 && sudo install -m 0755 kcode.phar /usr/local/bin/kcode
kcode --version
```

Or install it with Composer, and add Composer's global bin directory to `PATH`:

```bash
composer global require kariricode/devkit:1.16.1
```

[Releases](docs/RELEASES.md) describes the verification in detail and how to
upgrade.

## Usage

### A first result

With PHP 8.4, Composer, `kcode` and network access, paste this into a shell in
an empty directory. It writes a library of one class with its test, and checks
it:

```bash
mkdir -p src tests
cat > composer.json <<'JSON'
{
    "name": "acme/hello",
    "require": {"php": ">=8.4"},
    "autoload": {"psr-4": {"Acme\\Hello\\": "src/"}},
    "autoload-dev": {"psr-4": {"Acme\\Hello\\Tests\\": "tests/"}}
}
JSON
cat > src/Greeting.php <<'PHP'
<?php

declare(strict_types=1);

namespace Acme\Hello;

final class Greeting
{
    public function to(string $name): string
    {
        return "Hello, {$name}!";
    }
}
PHP
cat > tests/GreetingTest.php <<'PHP'
<?php

declare(strict_types=1);

namespace Acme\Hello\Tests;

use Acme\Hello\Greeting;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GreetingTest extends TestCase
{
    #[Test]
    public function greetsByName(): void
    {
        self::assertSame('Hello, Ada!', (new Greeting())->to('Ada'));
    }
}
PHP
kcode init
kcode quality
```

The last command exits 0, and its report ends with
`✓ All 4 tool(s) passed`. Now make the method `return 42;` and run
`kcode quality` again: PHPStan, Psalm and PHPUnit each report the mistake, and
the exit status is 1. The project has no QA package in `composer.json` and no
tool configuration of its own; `.kcode/` holds both, and `kcode init` put it in
`.gitignore`.

### In a project you have

```bash
cd /path/to/your-php-project
composer install
kcode init --config   # generate .kcode/, install the tools, scaffold devkit.php
# Review devkit.php before pinning the versions.
kcode init --lock     # write devkit.lock
kcode quality         # style check, PHPStan, Psalm and PHPUnit
```

`kcode` finds the source and test directories through the PSR-4 mappings of
`composer.json`, so a new project needs them before `kcode init`. A project
that already carries QA tools in `require-dev`, root tool configurations or
Docker scaffolding can preview their removal with `kcode migrate --dry-run`;
`--keep-configs` leaves the root configurations in place.
[Adoption](docs/ADOPTION.md) covers both cases.

### In a container

The same commands run in the generated PHP container:

```bash
kcode up
kcode --docker quality
kcode exec php -v
kcode down
```

### In CI and from an agent

`kcode quality --json` prints the result of each tool as one document, and
`kcode mcp` serves the safe commands to an MCP client. [CI](docs/CI.md) shows a
workflow that pins the PHAR by its digest, and
[AI agents](docs/AI-AGENTS.md) the client configuration.

## Configuration

A project adopts Devkit by running `kcode init`, or by committing `devkit.php`
or `devkit.lock`. In an adopted project a command installs the toolchain when it
is missing; `KCODE_NO_PROVISION=1` turns that off. Commit both files; `.kcode/`
is generated, and `kcode init` can recreate it at any time.

`devkit.php` returns the settings that differ from the defaults, for example:

```php
<?php

return [
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => ['infection/infection' => '0.35.10'],
    'docker' => ['services' => ['redis' => 'redis:7-alpine']],
];
```

- `quality_profile` selects the `generic` or the `kariricode` rule set, for a
  package of any vendor.
- `root_configs` gives a tool configuration committed at the project root
  precedence over the generated one, for a project with its own rules, analyser
  extensions or test bootstrap.
- `tools` adds a package to the toolchain or changes the constraint of one. Invalid entries identify their
  key in the diagnostic (since 1.16.0).
- `docker` describes the container: the PHP version, extensions, settings and
  services.
- `auto_provision`, absent here, says explicitly whether a command may install
  the toolchain.

A profile is a starting point, not a certification or a framework integration:
review the test suites, the PHP requirement, the root configurations and the
tool versions before you replace a gate that already works. See
[Configuration](docs/CONFIGURATION.md) for every setting and
[ADR-010](docs/adr/ADR-010-consumer-independence.md) for the independence from
KaririCode.

## Limits

- **It is not a sandbox.** `kcode` loads the project's autoloader and
  `devkit.php`, and its tools run the project's code: use it only on a project
  and a host you trust. The untrusted mode refuses every project command; it
  does not make one safe ([ADR-012](docs/adr/ADR-012-startup-trust-boundary.md)).
- **A passing `kcode quality` does not approve a release.** It runs no
  mutation, complexity, performance, secret or dependency check, and it skips a
  tool that is not installed. The project's own gates and review remain
  necessary ([ADR-010](docs/adr/ADR-010-consumer-independence.md)).
- **Validated on Linux x86-64 only,** with a Composer library and a Symfony
  application. macOS and other frameworks are not validated, and native Windows
  is not supported: use WSL2
  ([ADR-007](docs/adr/ADR-007-container-runtime.md),
  [adoption limits](docs/ADOPTION.md#limits-and-unsupported-environments)).
- **The generated PHPStan and Psalm configurations load no extension or
  plugin.** A project that needs one keeps its own configuration with
  `root_configs` ([ADR-009](docs/adr/ADR-009-root-config-precedence.md)).
- **The security commands install and authenticate no scanner.** They compare
  the executables you provide with the digests you pin, on a trusted Linux
  host, and the active scan reaches loopback targets only. A clean scan is not
  proof of security ([ADR-014](docs/adr/ADR-014-pinned-provider-admission.md)).
- **`secret:scan` and `perf:audit` look for known forms.** The first has a fixed
  set of credential patterns, the second eight kinds of loop, and either can
  miss a case ([ADR-027](docs/adr/ADR-027-performance-engineering-architecture.md),
  [what `secret:scan` reports](docs/EVIDENCE.md)).
- **`spec:check` reads declarations and committed configurations.** It does not
  prove that a component conforms
  ([ADR-024](docs/adr/ADR-024-specification-manifest.md)), and it does not know
  the documentation-portal profile of the Specification (§17.7).
- **The MCP server offers tools only,** and claims no full conformance with the
  revision 2026-07-28 ([ADR-020](docs/adr/ADR-020-agent-integration.md),
  [its limits](docs/AI-AGENTS.md#mcp-server)).
- **The PHAR build is not reproducible.** A local build of a tag can have
  another digest, so compare a download with the checksum of its release
  ([ADR-034](docs/adr/ADR-034-promote-the-admitted-phar.md),
  [Building](docs/BUILDING.md)).
- **An unknown key of `devkit.php` is ignored,** so a misspelled key has no
  effect ([SPEC-001 §5.5](docs/spec/SPEC-001-project-detection.md#55-unknown-keys)).

## Errors

`kcode` answers with its exit status, and writes the message of an error to
standard error:

| Exit status | Meaning |
|---|---|
| 0 | The command completed, and nothing it checks failed |
| 1 | A check failed, or `kcode` could not read or write a file of the project, or it refused an unknown command or, in most commands, a wrong setting of `devkit.php` |
| 2 | A command that decides on evidence, such as `assure`, `complexity`, `perf:audit`, `spec:check` or a `security:*` scan, was called wrongly or could not complete: it proves nothing. Also a wrong value of `KCODE_DOCKER`, `KCODE_NO_PROVISION` or `KCODE_UNTRUSTED` |
| 127 | The program that the command runs is not installed |

`test`, `cs:fix`, `rector`, `run` and `exec` return the status of the tool they
run, and `analyse` and `format` the highest of their two.
[Troubleshooting](docs/TROUBLESHOOTING.md) starts from the message or the
symptom.

## Conformance

Declared in `composer.json` under `extra.kariricode`, and checked by
`kcode spec:check` in CI:

| Standard | Declared |
|---|---|
| KaririCode Specification | 4.12.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |

[SECURITY.md](SECURITY.md#asvs-50-map) maps each level 1 requirement of the
ASVS to the test that verifies it, or says why it does not apply. The
[quality record](docs/quality/QD-V4120-COMPLIANCE.md) has the measured result of
each gate and the known divergences from the Specification. `kcode` checks other
projects against the version of the Specification it bundles, whose tag, commit
and digest are in
[`resources/specification/pin.json`](resources/specification/pin.json).

## Compatibility

`kcode` follows Semantic Versioning for what a project and its pipeline rely
on. From 1.15.0 on, a release of 1.x does not remove or rename a documented
command, option, exit status, `devkit.php` setting or environment variable, does
not give it another meaning, and does not remove or change a field of a JSON
document without a new schema version. A minor release may add any of them, and may
refuse a wrong value that an earlier release ignored; the changelog then says how
to upgrade.

Not covered: the text of messages and human output, the generated files and
caches of `.kcode/`, performance, what a check finds (new tool versions, rules
and budgets can report more or less; `devkit.lock` pins the tools), the
experimental commands, and the PHP classes of the package, which are not an API
and carry `@internal`. [ADR-042](docs/adr/ADR-042-compatibility-promise.md)
records the promise and [ADR-045](docs/adr/ADR-045-php-types-are-internal.md)
the tier of the classes.

## Development

```bash
composer install
php bin/kcode init
php bin/kcode quality
php -d phar.readonly=0 bin/build-phar.php
php build/kcode.phar --help
php build/kcode.phar --no-docker evidence self-test
```

The Composer scripts and the `Makefile` wrap the same steps:
`composer kcode:quality`, `composer build` and `make help` are examples.
The DevKit also provides its [full mutation campaign](docs/MUTATION.md#devkit-self-testing).
The Specification §29.1 aliases (since 1.16.0) are `composer phpstan`, `composer cs-check`,
`composer complexity`, `composer perf-audit`, `composer test` and `composer psalm`.
They delegate to the DevKit commands using the committed configuration.
`composer security` (since 1.16.1) runs the security gate; it needs a clean checkout
and the pinned Gitleaks and Semgrep.
`composer test-conformance` (since 1.16.0) runs the source and test
checks of §29.2 that are automated so far; the [quality record](docs/quality/QD-V4120-COMPLIANCE.md)
names the rules it does not cover.
[Building](docs/BUILDING.md) describes the PHAR build, and [CI](docs/CI.md)
the gates a pull request passes.

## Documentation

| Guide | Purpose |
|---|---|
| [Handbook](docs/README.md) | Where to start, by reader |
| [Adoption](docs/ADOPTION.md) | New and existing projects |
| [CLI](docs/CLI.md) | Commands and options |
| [Configuration](docs/CONFIGURATION.md) | `devkit.php` settings and version locking |
| [Docker](docs/DOCKER.md) | Container runtime |
| [CI](docs/CI.md) | Reproducible gates |
| [Troubleshooting](docs/TROUBLESHOOTING.md) | Diagnosing failures |
| [Evidence](docs/EVIDENCE.md), [Mutation](docs/MUTATION.md) | Shared checks, evidence tools and mutation testing |
| [Documentation commands](docs/DOCUMENTATION.md) | Documentation sources, verification and export |
| [AI agents](docs/AI-AGENTS.md) | JSON output, the Agent Skill and the MCP server |
| [Security scan](docs/security/SECURITY-SCAN.md), [Supply chain](docs/security/SUPPLY-CHAIN.md) | The security commands and the release admission |
| [Architecture](docs/ARCHITECTURE.md) | Components, lifecycle and the engineering assurance vision |
| [Building](docs/BUILDING.md), [Releases](docs/RELEASES.md) | Building and verifying the artifact |
| [Technical index](docs/INDEX.md) | Specifications, ADRs and the security engineering documents |
| [README standard](docs/README-STANDARD.md) | The README layout and GitHub About of every KaririCode repository |

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes, and
keep sensitive details out of public issues. SECURITY.md also holds the threat
model, the ASVS map and the supply chain (since 1.7.0).

`kcode` executes the project it runs in, and its security commands keep that
boundary: they run on a trusted Linux host, with executables you pin, and are
neither a sandbox nor an independent trust service. [Limits](#limits) says what
follows from that.

- [Threat model](docs/security/THREAT-MODEL.md) and
  [security architecture](docs/security/SECURITY-ARCHITECTURE.md)
- [Composer security provider](docs/security/COMPOSER-PROVIDER.md),
  [unified security scan](docs/security/SECURITY-SCAN.md) and
  [opt-in image and application scans](docs/security/ADVANCED-CHECKS.md)
- [Supply chain](docs/security/SUPPLY-CHAIN.md) and
  [policy and evidence](docs/security/SECURITY-POLICY.md)
- [Regression and acceptance record](docs/security/SECURITY-REGRESSION.md)

## Contributing

Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/devkit/issues). Pull requests
use English Conventional Commits and must pass the CI gates.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
