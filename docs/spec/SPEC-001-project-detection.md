# SPEC-001: Project Detection and Configuration Merging

**Version:** 1.15.0
**Status:** Normative
**Date:** 2025-02-28 (revised 2026-12-28)
**Author:** Walmir Silva

## 1. Purpose

This specification defines how KaririCode Devkit detects project structure, loads configuration overrides, and produces the `ProjectContext` snapshot consumed by all generators and runners.

## 2. Scope

Covers `ProjectLocator`, `ProjectDetector`, `DevkitConfig`, `ProjectContext` and `DockerSettings`. Does not cover config file generation (see [ADR-003](../adr/ADR-003-config-generation.md)), the command interface (see [SPEC-002](SPEC-002-cli-interface.md)) or tool execution (see [SPEC-003](SPEC-003-tool-runner.md)).

## 3. Terminology

| Term | Definition |
|---|---|
| **Project root** | Nearest directory, from the current directory upwards, containing `composer.json` (§4.0) |
| **KaririCode component** | Project whose Composer name starts with `kariricode/`, or that has a `devkit.php` (§4.3.11) |
| **Adopted project** (since 1.4.0) | Composer project whose resolved auto-provision policy is enabled (§4.3.11) |
| **Devkit directory** | `{project_root}/.kcode/` |
| **Override file** | `devkit.php` (project root) — optional PHP file returning an associative array |
| **ProjectContext** | Immutable snapshot containing all resolved configuration values |

## 4. Detection pipeline

### 4.0 Project root location (since 1.2.0)

```php
// illustrative: an excerpt, not a program
ProjectLocator::locate(string $startDirectory): string
```

Walks up from `$startDirectory` to the nearest directory that contains `composer.json`, so a global `kcode` works from any subdirectory. A start directory inside `.kcode/` is first moved to the directory that owns `.kcode/`, because `.kcode/composer.json` is the generated toolchain manifest. Throws `ProjectManifestNotFoundException::atPath()` when the filesystem root is reached. `Devkit::context()` always detects from the located root.

### 4.1 Entry point

```php
// illustrative: an excerpt, not a program
ProjectDetector::detect(string $workingDirectory): ProjectContext
```

**Precondition:** `$workingDirectory` must be an absolute path.

**Throws:** `ProjectManifestNotFoundException::atPath()` when `composer.json` is absent, and `UnreadableProjectFileException::atPath()` when it cannot be read (since 1.16.1; earlier releases reported it as absent). A `composer.json` that is not valid JSON, or that does not decode to an array, throws `InvalidProjectManifestException::atPath()` (since 1.4.0); up to 1.3.1 the `JsonException` of the decoder propagated.

### 4.2 Detection sequence

```text
1. Parse composer.json (JSON decode with JSON_THROW_ON_ERROR)
2. Load `devkit.php` from project root via DevkitConfig
3. For each configuration key:
   a. Check devkit.php override
   b. Fall back to composer.json detection
   c. Fall back to ecosystem default
4. Construct ProjectContext (immutable)
```

### 4.3 Detection rules

#### 4.3.1 Project name

| Priority | Source | Example |
|---|---|---|
| 1 | `devkit.php → project_name` | `"kariricode/parser"` |
| 2 | `composer.json → name` | `"kariricode/parser"` |
| 3 | `basename($workingDirectory)` | `"parser"` |

#### 4.3.2 Namespace

| Priority | Source | Example |
|---|---|---|
| 1 | `devkit.php → namespace` | `"KaririCode\\Parser"` |
| 2 | First key in `autoload.psr-4` | `"KaririCode\\Parser\\"` → `"KaririCode\\Parser"` |
| 3 | Literal `"App"` | — |

The trailing backslash from PSR-4 keys is stripped via `rtrim($ns, '\\')`.

#### 4.3.3 PHP version

| Priority | Source | Example |
|---|---|---|
| 1 | `devkit.php → php_version` | `"8.4"` |
| 2 | First `\d+\.\d+` match in `require.php` | `">=8.4"` → `"8.4"` |
| 3 | Literal `"8.4"` | — |

#### 4.3.4 Source directories

| Priority | Source | Result |
|---|---|---|
| 1 | `devkit.php → source_dirs` | The override as written; relative paths are relative to the project root |
| 2 | `autoload.psr-4` values | Absolute paths for existing directories |
| 3 | Fallback: `['src']` if directory exists | Single-element list |

#### 4.3.5 Test directories

| Priority | Source | Result |
|---|---|---|
| 1 | `devkit.php → test_dirs` | The override as written; relative paths are relative to the project root |
| 2 | `autoload-dev.psr-4` values | Absolute paths for existing directories |
| 3 | Fallback: `['tests']` if directory exists | Single-element list |

**Important:** Source and test fallbacks use distinct default directories (`src` vs `tests`) to prevent misidentification.

#### 4.3.6 Test suites

| Priority | Source |
|---|---|
| 1 | `devkit.php → test_suites` |
| 2 | Auto-detected from test directory subdirectories |

Auto-detection scans for standard suite names in order: `Unit`, `Integration`, `Conformance`, `Functional`. Each existing subdirectory becomes a named suite.

If no standard subdirectories exist, a single `Default` suite is registered pointing to the first test directory.

#### 4.3.7 PHPStan level

| Priority | Source | Default |
|---|---|---|
| 1 | `devkit.php → phpstan_level` | — |
| 2 | Ecosystem default | `9` |

#### 4.3.8 Psalm level

| Priority | Source | Default |
|---|---|---|
| 1 | `devkit.php → psalm_level` | — |
| 2 | Ecosystem default | `3` |

#### 4.3.9 CS-Fixer rules

Override rules are **merged** with ecosystem defaults via `array_merge()`. This means override keys replace defaults with the same key, and new keys are added.

#### 4.3.10 Rector sets

Override sets **replace** ecosystem defaults entirely (not merged). This is because set order matters and partial merging could produce invalid configurations.

#### 4.3.11 KaririCode component (since 1.2.0)

| Source | Value |
|---|---|
| `devkit.php` exists (even empty) | `true` |
| `composer.json` → `name` starts with `kariricode/` (case-insensitive) | `true` |
| otherwise | `false` |

Stored as `ProjectContext::$kaririCodeComponent`. Components are provisioned on demand ([ADR-008](../adr/ADR-008-on-demand-provisioning.md)).

Adoption policy (since 1.4.0): the detector also resolves `ProjectContext::$autoProvision`, and on-demand provisioning reads that value instead of `$kaririCodeComponent` (SPEC-002 §4.4, [ADR-010](../adr/ADR-010-consumer-independence.md)).

| Priority | Source | Value |
|---|---|---|
| 1 | `devkit.php → auto_provision` (bool) | The configured value |
| 2 | `devkit.php`, `devkit.lock` or `.kcode/` exists, or the Composer name starts with `kariricode/` | `true` |
| 3 | otherwise | `false` |

#### 4.3.12 Docker settings (since 1.2.0)

`devkit.php` → `docker` is parsed into a `DockerSettings` value object. Every key is optional and type-checked; errors name the key as `docker.<key>`.

| Key | Type | Default |
|---|---|---|
| `enabled` | bool | `false` (run tools in the container without `--docker`) |
| `php_version` | string | detected PHP version (§4.3.3) |
| `image` | ?string | `null` — build `.kcode/docker/Dockerfile` |
| `extensions` | list<string> | `['pcov', 'xdebug', 'intl', 'zip']` (replaces) |
| `packages` | list<string> | `[]` — extra Alpine packages |
| `ini` | array<string, scalar> | `[]` — merged over the kcode php.ini defaults |
| `environment` | array<string, scalar> | `[]` — merged into the php service environment |
| `ports` | list<string> | `[]` |
| `services` | array<string, string\|array> | `[]` — sidecars: image name or Compose service |
| `service` | array<string, mixed> | `[]` — raw Compose keys merged into the php service (maps merge, lists append, scalars replace) |

#### 4.3.13 Root configs opt-in (since 1.2.1)

`devkit.php` → `root_configs` (bool, default `false`) is stored as `ProjectContext::$rootConfigs`. When `true`, runners use committed root tool configs (SPEC-003 §4.5); otherwise the generated `.kcode/` configs.

#### 4.3.14 Quality profile, assurance and performance settings

`devkit.php` → `quality_profile` selects the defaults of §7.4. Its values are `generic` and `kariricode`; any other value throws `InvalidDevkitConfigurationException::expectedQualityProfile()`. Without the key, a project whose Composer name starts with `kariricode/` gets `kariricode` and every other project gets `generic`. It is stored as `ProjectContext::$qualityProfile`.

`devkit.php` → `assurance` (array, default `[]`) is stored as written in `ProjectContext::$assurance`. `AssurancePlan` validates it when `kcode assure` runs.

Since 1.7.0, `devkit.php` → `performance` (array, default `[]`) is stored as written in `ProjectContext::$performance`. `PerformancePolicy` validates it when `kcode perf:audit` runs, and `BenchmarkPlan` when `kcode perf:cachegrind` runs ([SPEC-015](SPEC-015-performance-audit-and-evidence.md#6-configuration)).

[Configuration](../CONFIGURATION.md) describes `quality_profile`, `auto_provision`, `assurance` and `performance` for users.

## 5. `DevkitConfig`

### 5.1 File location

The `devkit.php` file lives at the **project root** (not inside `.kcode/`). This separation ensures:

- `devkit.php` is committed to git (user-owned configuration).
- `.kcode/` is gitignored (generated, deterministic output).

Scaffold with `kcode init --config`.

### 5.2 File format

```php
<?php return [
    'key' => 'value',
    // ...
];
```

The file must return an associative array. Non-array returns throw `InvalidDevkitConfigurationException::configurationMustReturnArray()`.

### 5.3 Type safety

Since 1.7.0, `DevkitConfig` reads each setting through a typed reader: `bool()`, `int()`, `string()`, `stringList()`, `stringMap()`, `map()` and `array()`. A reader returns the default when `devkit.php` does not set the key. When the key holds another type, or a list or map holds an entry of another type, it throws `InvalidDevkitConfigurationException::typeMismatch()`, which names the key and the expected type:

```php
// illustrative: an excerpt, not a program
$config->int('phpstan_level', 9);           // 'phpstan_level' => 8 gives 8
$config->int('phpstan_level', 9);           // 'phpstan_level' => '8' throws: Expected integer, got string.
$config->stringList('source_dirs', null);   // no 'source_dirs' gives null: detect from composer.json (§4.3.4)
$config->stringList('source_dirs', null);   // 'source_dirs' => ['src', 7] throws: Expected a list of strings, got array.
```

`toolVersions()` reads `tools` through `stringMap()` (since 1.15.0). Up to 1.14.2 it returned the default toolchain for a `tools` that was not an array and left out an entry whose constraint was not a string, so the project ran tools it had not chosen (KaririCode Specification §31.1, E-095).

`array()` checks only that the value is an array: the entries of `assurance` and `performance` are checked by the command that reads them (§4.3.14, §5.5). Up to 1.6.0, `get()` compared the type of an override with that of its default, and a `null` default skipped the check, so a `source_dirs` of another type reached the generated configurations.

### 5.4 Opt-in marker (since 1.2.0)

`DevkitConfig::$exists` is `true` whenever `devkit.php` exists, even when it returns an empty array. It marks a project as a KaririCode component (§4.3.11). Since 1.4.0 it also marks the project as adopted, unless `auto_provision` is `false`.

### 5.5 Unknown keys

Unknown keys in `devkit.php` are silently ignored. This provides forward-compatibility — a newer Devkit version can introduce keys without breaking older config files. Entries inside `assurance` (since 1.4.0) and `performance` (since 1.7.0) are the exceptions: `kcode assure` rejects an unknown entry of `assurance`, and `kcode perf:audit` and `kcode perf:cachegrind` reject an unknown key of `performance`.

## 6. `ProjectContext`

### 6.1 Invariants

- Detected directory paths in `$sourceDirs` and `$testDirs` are absolute. A `source_dirs` or `test_dirs` override is stored as written (§4.3.4, §4.3.5); consumers read both through `relativeSourceDirs()` and `relativeTestDirs()` (§6.2).
- `$devkitDir` and `$buildDir` are derived deterministically from `$projectRoot`.
- The object is `final readonly` — no mutation after construction.

### 6.2 Path utilities

```php
// illustrative: an excerpt, not a program
$ctx->configPath('phpstan.neon')      // → /project/.kcode/phpstan.neon
$ctx->rootPath('devkit.lock')         // → /project/devkit.lock (since 1.2.0)
$ctx->buildPath('coverage')           // → /project/.kcode/build/coverage
$ctx->relativeSourceDirs()            // → ['src']
$ctx->relativeTestDirs()              // → ['tests']
$ctx->relativize('/project/src')      // → 'src'
```

`relativize()` strips the `$projectRoot` prefix. Paths not under the project root are returned unchanged.

## 7. Ecosystem defaults

Up to 1.3.1 these are the defaults of every project. Since 1.4.0 they are the defaults of the `kariricode` quality profile only (§7.4).

### 7.1 CS-Fixer rules

```text
@PSR12, @PHP84Migration, array_syntax (short), ordered_imports (alpha),
no_unused_imports, trailing_comma_in_multiline, phpdoc_scalar,
unary_operator_spaces, binary_operator_spaces, blank_line_before_statement,
class_attributes_separation, method_argument_space,
single_trait_insert_per_statement, declare_strict_types,
native_function_invocation (@compiler_optimized, namespaced),
not_operator_with_successor_space
```

### 7.2 Rector sets

```text
LevelSetList::UP_TO_PHP_84, SetList::CODE_QUALITY, SetList::DEAD_CODE,
SetList::TYPE_DECLARATION
```

Up to 1.4.0 the list also named `SetList::EARLY_RETURN`. Rector removed that set when it moved the early-return rules into `SetList::CODE_QUALITY`, and a generated configuration that names a removed set stops Rector before it reads a file. The list no longer names it (since 1.5.0).

### 7.3 Default exclusions

- Analysis excludes (`exclude_dirs`): `src/Contract` (interfaces are analyzed via implementors). Only the generated PHPStan configuration applies them; since 1.2.2 it marks each path as optional, so a project without that directory is still analyzed.
- Coverage excludes (`coverage_exclude`): none.

### 7.4 Quality profiles

`quality_profile` (§4.3.14) selects one of two sets of defaults. Overrides apply to both in the same way (§4.3.9, §4.3.10).

| Default | `kariricode` | `generic` |
|---|---|---|
| CS-Fixer rules | §7.1 | `@PSR12` |
| Rector sets | §7.2 | `SetList::CODE_QUALITY` |
| Analysis excludes | `src/Contract` | none |
| Coverage excludes | none | none |

The generated `rector.php` calls `withPhpSets(php84: true)` for the `kariricode` profile only, so the `generic` profile does not force an upgrade to PHP 8.4.
