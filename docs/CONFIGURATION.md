# Configuration and reproducibility

[Handbook](README.md) · [CLI](CLI.md) · [Architecture](ARCHITECTURE.md)

`kcode` derives its settings from `composer.json` and built-in defaults, and
`devkit.php` at the project root overrides them. `kcode init --config`
scaffolds that file. It is executable PHP that returns an array, and `kcode`
runs it, so review it like any other code. Unknown keys are ignored: a
misspelled key has no effect. A known key whose value has another type stops
the command with a message that names the key and the type it expects; an
absent key takes its default. Do not edit the configuration generated in
`.kcode/`, because `kcode init` writes it again.

```php
<?php

declare(strict_types=1);

return [
    'php_version' => '8.4',
    'phpstan_level' => 9,
    'psalm_level' => 3,
    'root_configs' => true,
    'tools' => [
        'phpunit' => '^12.5',
        'infection/infection' => '0.35.10',
    ],
    'docker' => ['enabled' => false],
];
```

Infection is optional. The example pins its version; its configuration,
`infection.json5`, remains the project's: see [Mutation testing](MUTATION.md).

```mermaid
flowchart TD
    A["Built-in defaults + Composer metadata"] --> B["devkit.php overrides"]
    B --> C["Generated configs and manifest"]
    L["devkit.lock"] --> I["Resolved tool installation"]
    C --> I
    C --> D{"root_configs enabled and file exists?"}
    D -->|Yes| E["Root config"]
    D -->|No| F["Generated config"]
    E --> G["Runner"]
    F --> G
    I --> G
```

## Detection

| Value | Detected from |
|---|---|
| Project name | `name` in `composer.json`, or the directory name |
| Namespace | The first PSR-4 namespace of `autoload`, or `App` |
| PHP version | The first `major.minor` of `require.php`, or `8.4` |
| Source directories | The existing PSR-4 directories of `autoload`, or `src/` |
| Test directories | The existing PSR-4 directories of `autoload-dev`, or `tests/` |
| Test suites | `Unit`, `Integration`, `Conformance` and `Functional` under the test directories, or one `Default` suite |

The toolchain defaults to PHPUnit `^12.5`, PHPStan `^2.0`, PHP-CS-Fixer
`^3.64`, Rector `^2.0` and Psalm `^6.0`. `tools` adds packages by their
Composer name and changes a default by its short name (`phpunit`, `phpstan`,
`php-cs-fixer`, `rector`, `psalm`) or package name. Each constraint is a
string; a `tools` of any other shape is refused (since 1.15.0; earlier releases
left the wrong entries out in silence). Invalid entries identify their exact
`tools` key without echoing the constraint value (since 1.16.0).

## Settings

| Key | Type | Default | Merge strategy |
|---|---|---|---|
| `quality_profile` | `string` | `kariricode` for a `kariricode/*` package, `generic` otherwise | Replace |
| `auto_provision` | `bool` | `true` when the project is adopted | Replace; `KCODE_NO_PROVISION` wins |
| `project_name` | `string` | From `composer.json` | Replace |
| `namespace` | `string` | From PSR-4 autoload | Replace |
| `php_version` | `string` | From `require.php` | Replace |
| `phpstan_level` | `int`, 0 to 10, the highest is the strictest | `9` | Replace |
| `psalm_level` | `int`, 1 to 8, the lowest is the strictest | `3` | Replace |
| `source_dirs` | `list<string>` | From PSR-4 autoload | Replace |
| `test_dirs` | `list<string>` | From PSR-4 autoload-dev | Replace |
| `exclude_dirs` | `list<string>` | From the quality profile; PHPStan applies it, the other tools do not | Replace |
| `test_suites` | `array<string, string>` | Detected | Replace |
| `coverage_exclude` | `list<string>` | `[]` | Replace |
| `cs_fixer_rules` | `array<string, mixed>` | From the quality profile | Merge: your rules win |
| `rector_sets` | `list<string>` | From the quality profile | Replace |
| `tools` | `array<string, string>` | PHPUnit, PHPStan, PHP-CS-Fixer, Rector, Psalm | Merge, by short name or package name |
| `root_configs` | `bool` | `false` | Replace; `true` gives committed root tool configs precedence |
| `docker.enabled` | `bool` | `false` | Replace |
| `docker.php_version` | `string` | `php_version` | Replace |
| `docker.image` | `?string` | `null`: build `.kcode/docker/Dockerfile` | Replace |
| `docker.extensions` | `list<string>` | `pcov`, `xdebug`, `intl`, `zip` | Replace |
| `docker.packages` | `list<string>` | `[]` | Replace |
| `docker.ini` | `array<string, scalar>` | No memory limit, UTC, errors shown, Xdebug off | Merge |
| `docker.environment` | `array<string, scalar>` | `HOME`, Composer home and cache, Git `safe.directory` | Merge |
| `docker.ports` | `list<string>` | `[]` | Replace |
| `docker.services` | `array<string, string\|array>` | `[]` | Replace |
| `docker.service` | `array<string, mixed>` | `[]` | Maps merge, lists append, scalars replace |
| `performance.disabled_rules` | `list<string>` | `[]` | Replace; `KC-PERF` rules `kcode perf:audit` leaves out |
| `performance.audit_baseline` | `?string` | `null` | Replace; a JSON object of accepted findings and their reasons |
| `performance.benchmarks` | `array<string, array>` | `[]` | Replace; by name, `script` inside the project and optional `arguments`, `warmup` (by default the specification's, 1) and `reference` |
| `performance.modes` | `list<string>` | The specification's: `opcache`, `jit` | Replace; `plain`, `opcache`, `jit` |
| `performance.tolerance` | `float` | The specification's: `0.01` | Replace; above 0, at most the specification's ceiling, 0.5 |
| `performance.instruction_baseline` | `string` | `performance-baseline.json` | Replace |
| `assurance.profile` | `string` | `standard` | Replace; the profile `kcode assure` runs without `--profile` |
| `assurance.profiles` | `array<string, array<string, bool\|array>>` | `[]` | Per profile and control: `true` adds, `false` removes, an array sets `required` and `arguments` |

## Environment variables

| Variable | Effect |
|---|---|
| `KCODE_DOCKER` | `1`, `true`, `yes` or `on` makes `--docker` the default; `0`, `false`, `no` or `off` makes it `--no-docker` |
| `KCODE_NO_PROVISION` | `1`, `true`, `yes` or `on` turns off on-demand provisioning of the toolchain, and `0`, `false`, `no` or `off` leaves it on; in container mode `kcode` still generates the missing container files and starts the container |
| `KCODE_UNTRUSTED` | `1` starts the [untrusted mode](CLI.md#startup-trust-mode) |
| `KCODE_DOCKER_BINARY` | Container CLI, `docker` by default |
| `COMPOSER_BINARY` | Composer executable on the host, for the toolchain and, since 1.5.0, for the audit of `kcode security`; otherwise `composer` on `PATH`, then the usual install paths for the toolchain and the vendor binary for the audit |
| `XDEBUG_MODE`, `XDEBUG_CONFIG`, `XDEBUG_SESSION` | Forwarded into the container for each command |

An unset or empty variable keeps the default. `KCODE_DOCKER` and
`KCODE_NO_PROVISION` take the values above in any letter case, and any other
value is refused before the command runs, with exit 2 and a message that names
the variable (since 1.15.0; earlier releases ignored it).

## File ownership

| File | Location | Committed | Managed by |
|---|---|---|---|
| `devkit.php` | Project root | Yes | You |
| `devkit.lock` | Project root | Yes, when you pin the toolchain | `kcode init --lock` |
| `.kcode/` | Project root | No: `kcode init` adds it to `.gitignore` | `kcode` |

## Safe dependency updates

`kcode init --lock` copies the resolved toolchain lock, `.kcode/composer.lock`,
to `devkit.lock`. Commit it: every later installation uses it, so a local run
and CI resolve the same tool versions. Pinning the launcher does not pin the
tools; the lock does.

For a deliberate upgrade, review the constraints, keep the old lock for
comparison, regenerate it with `kcode init --lock` as part of the reviewed
change and inspect the diff. Never discard a lock only to make CI pass. A
reproducible gate also pins the project's own dependency graph, the launcher
digest and the execution environment: see [CI](CI.md) and [Docker](DOCKER.md).

## Quality profiles

`quality_profile` selects the default rules:

| | `generic` | `kariricode` |
|---|---|---|
| PHP-CS-Fixer | `@PSR12` | `@PSR12`, `@PHP84Migration` and stricter formatting rules, such as `declare_strict_types` and ordered imports |
| Rector | Code quality | PHP 8.4 level set, code quality, dead code, early return and type declarations |
| `exclude_dirs` | None | `src/Contract` |

A `kariricode/*` package defaults to `kariricode` and every other project to
`generic`; an explicit setting applies to any vendor. Up to 1.3.1, every
project received the `kariricode` defaults, so a project that relies on them
keeps them by setting `'quality_profile' => 'kariricode'`. `cs_fixer_rules`
merges into the rules of the profile; `rector_sets` and `exclude_dirs` replace
its values. The full rule lists are in `src/Core/ProjectDetector.php`.

`auto_provision` decides whether a command installs a missing toolchain.
Without it, the project counts as adopted, and is provisioned, when it has
`devkit.php`, `devkit.lock` or `.kcode/`, or is a `kariricode/*` package. A
committed `devkit.lock` marks adoption only; it does not select a profile.
`false` turns provisioning off even when `.kcode/` exists, and `kcode init`
still installs the toolchain. `KCODE_NO_PROVISION` wins over every setting.
Review the generated configuration after changing either setting.

## Assurance profiles

[`kcode assure`](CLI.md#unified-assurance-run) has two profiles, `fast` and `standard`.
They are fixed defaults, and the project changes them under `assurance` in `devkit.php`. There is no
third profile: a stricter or a custom selection is expressed here.

```php
return [
    'assurance' => [
        'profile' => 'standard',
        'profiles' => [
            'fast' => [
                'complexity' => true,
            ],
            'standard' => [
                'tests' => ['arguments' => ['--suite=Unit']],
                'mutation' => ['required' => false],
                'secrets' => true,
                'dependencies' => false,
                'security-scan' => ['required' => true],
            ],
        ],
    ],
];
```

| Entry | Effect |
|---|---|
| `'profile' => 'fast'` | The profile of a run without `--profile`. Default: `standard`. |
| `'<control>' => true` | Adds the control to the profile, as a required one. A control the profile already selects keeps its setting. |
| `'<control>' => false` | Removes the control from the profile. The plan and the summary name it as removed. |
| `'<control>' => ['required' => false]` | Makes the control optional: it is shown, and it may be unavailable without changing the result. `true` makes an optional control of the profile required. |
| `'<control>' => ['arguments' => [...]]` | Appends up to 32 arguments to the command of the control. Each one is a string of 1 to 1024 characters without control characters. |

The controls are the eleven of the [CLI reference](CLI.md#unified-assurance-run). The example
gives the `standard` profile `style`, `static-analysis`, `tests` limited to one suite, `secrets` and a
required `security-scan`, with `mutation` as an optional control and without the dependency audit.
`kcode assure --plan` prints the effective plan: every control with its command, whether it is
required, whether the profile or the project set it, and the controls the project removed.

The settings are checked on every run and every `--plan`, for both profiles. An unknown entry, a wrong
type or an unknown control is refused with exit 2 and a message that names the entry by its position
and repeats no project text. The thresholds of a control stay where the control reads them today:
`phpstan_level`, `psalm_level`, the tool configuration files, the complexity baseline, the `performance`
settings and the owner policy of the security scan. `mutation` needs Infection in `tools`. No entry selects `security:image`
or `security:dast`.
