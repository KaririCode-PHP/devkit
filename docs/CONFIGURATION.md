# Configuration and reproducibility

[Handbook](README.md) · [Architecture](ARCHITECTURE.md)

Run kcode init --config to scaffold overrides. devkit.php is executable PHP returning an associative array: review it before running. Unknown keys may be ignored. Do not edit generated .kcode configuration directly.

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

Infection is optional; the example pins the version but does not configure its policy. Resolve a compatible toolchain before adopting it.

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

The project name, first PSR-4 namespace, existing source/test directories, first major.minor PHP constraint and standard suites are detected from composer.json. Overrides win. Default tool constraints: PHPUnit ^12.5, PHPStan ^2.0, CS-Fixer ^3.64, Rector ^2.0, Psalm ^6.0. Additional tools use Composer package names. Root configs opt in for PHPUnit, PHPStan, Psalm, Rector and CS-Fixer.

### Override reference

| Key | Type | Default | Merge strategy |
|---|---|---|---|
| `quality_profile` | `string` | `generic`; legacy `kariricode/*` retains `kariricode` | Replace |
| `auto_provision` | `bool` | Adoption markers or legacy compatibility | Replace; environment opt-out wins |
| `project_name` | `string` | From `composer.json` | Replace |
| `namespace` | `string` | From PSR-4 autoload | Replace |
| `php_version` | `string` | From `require.php` | Replace |
| `phpstan_level` | `int` | `9` | Replace |
| `psalm_level` | `int` | `3` | Replace |
| `source_dirs` | `list<string>` | From PSR-4 autoload | Replace |
| `test_dirs` | `list<string>` | From PSR-4 autoload-dev | Replace |
| `exclude_dirs` | `list<string>` | `[]` generic; `['src/Contract']` KaririCode profile | Replace |
| `test_suites` | `array<string, string>` | Auto-detected | Replace |
| `coverage_exclude` | `list<string>` | `[]` | Replace |
| `cs_fixer_rules` | `array<string, mixed>` | Selected quality profile | **Merge** (your rules win) |
| `rector_sets` | `list<string>` | Selected quality profile | Replace |
| `tools` | `array<string, string>` | PHPUnit, PHPStan, PHP-CS-Fixer, Rector, Psalm | **Merge** (short names or package names) |
| `root_configs` | `bool` | `false` | Replace — `true` makes committed root tool configs win |
| `docker.enabled` | `bool` | `false` | Replace |
| `docker.php_version` | `string` | `php_version` | Replace |
| `docker.image` | `?string` | `null` (build `.kcode/docker/Dockerfile`) | Replace |
| `docker.extensions` | `list<string>` | `pcov, xdebug, intl, zip` | Replace |
| `docker.packages` | `list<string>` | `[]` | Replace |
| `docker.ini` | `array<string, scalar>` | memory, timezone, Xdebug off | **Merge** |
| `docker.environment` | `array<string, scalar>` | HOME, Composer, git safe.directory | **Merge** |
| `docker.ports` | `list<string>` | `[]` | Replace |
| `docker.services` | `array<string, string\|array>` | `[]` | Replace |
| `docker.service` | `array<string, mixed>` | `[]` | Maps merge, lists append, scalars replace |
| `assurance.profile` (unreleased) | `string` | `standard` | Replace — the profile `kcode assure` runs without `--profile` |
| `assurance.profiles` (unreleased) | `array<string, array<string, bool\|array>>` | `[]` | Per profile and control: `true` adds, `false` removes, an array sets `required` and `arguments` |

### Environment variables

| Variable | Effect |
|---|---|
| `KCODE_DOCKER=1` / `0` | Default for `--docker` / `--no-docker` |
| `KCODE_NO_PROVISION=1` | Disable on-demand provisioning |
| `KCODE_DOCKER_BINARY` | Container CLI (default `docker`) |
| `COMPOSER_BINARY` | Composer executable on the host |
| `XDEBUG_MODE`, `XDEBUG_CONFIG`, `XDEBUG_SESSION` | Forwarded into the container per command |

### File ownership

| File | Location | Committed | Managed by |
|---|---|---|---|
| `devkit.php` | Project root | Yes | Developer |
| `devkit.lock` | Project root | Yes (optional) | `kcode init --lock` |
| `.kcode/` | Project root | No (gitignored) | kcode |


## Safe dependency updates

Use kcode init --lock and commit devkit.lock. Pinning the launcher does not pin the resolved tools. For deliberate upgrades, review constraints, back up the old lock, remove or regenerate it only as part of the reviewed update, resolve, run kcode init --lock and inspect the diff. Never discard a lock just to make CI pass. Also pin the project dependency graph, launcher digest and execution environment. See [CI](CI.md) and [Docker](DOCKER.md).

## Independent quality profiles (Unreleased)

The generic profile uses PSR-12, no default analysis exclusions, and Rector CODE_QUALITY without automatic PHP 8.4 migration. The optional `kariricode` profile preserves historical rules. Explicit `quality_profile` and `auto_provision` apply equally to every Composer vendor. Existing KaririCode packages keep legacy defaults until explicitly configured. A committed `devkit.lock` is an adoption marker; it does not select a quality profile. Explicit `auto_provision => false` disables on-demand provisioning even if `.kcode/` exists; explicit `kcode init` remains available. `KCODE_NO_PROVISION=1` overrides all adoption settings. Review generated configs before use; generic defaults changed from previous versions, and consumers can explicitly select the historical profile to preserve them.

## Assurance profiles (unreleased)

[`kcode assure`](CLI.md#unified-assurance-run-unreleased) has two profiles, `fast` and `standard`.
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

The controls are the ten of the [CLI reference](CLI.md#unified-assurance-run-unreleased). The example
gives the `standard` profile `style`, `static-analysis`, `tests` limited to one suite, `secrets` and a
required `security-scan`, with `mutation` as an optional control and without the dependency audit.
`kcode assure --plan` prints the effective plan: every control with its command, whether it is
required, whether the profile or the project set it, and the controls the project removed.

The settings are checked on every run and every `--plan`, for both profiles. An unknown entry, a wrong type or an
unknown control is refused with exit 2 and a message that names the entry by its position and repeats
no project text. The thresholds of a control stay where the control reads them today: `phpstan_level`,
`psalm_level`, the tool configuration files, the complexity baseline and the owner policy of the
security scan. `mutation` needs Infection in `tools`. No entry selects `security:image` or
`security:dast`.
