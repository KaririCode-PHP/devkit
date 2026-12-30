# SPEC-002: CLI Command Interface and Execution Pipeline

**Version:** 1.15.0
**Status:** Normative
**Date:** 2025-02-28 (revised 2026-12-28)
**Author:** Walmir Silva

## 1. Purpose

This specification defines the CLI interface, command dispatch, argument parsing, and output formatting for the `kcode` binary.

## 2. Binary invocation

```text
kcode <command> [options] [arguments]
kcode --help | -h | help
kcode --help --json                       (since 1.5.0)
kcode <command> --help | -h               (since 1.5.0)
kcode --version | -V
kcode <command> --docker | --no-docker   (since 1.2.0)
kcode --untrusted security:doctor        (since 1.4.0)
```

`kcode --help --json` prints the command list as one JSON document: for each command its name, its description, whether it prepares the toolchain or the container (§4.4) and whether it accepts `--json` (§3.2). It reads no project.

`--docker` / `--no-docker` are global: they are removed from the arguments before dispatch, wherever they appear before a literal `--`. Precedence: flag › `KCODE_DOCKER` (`1|true|yes|on`, `0|false|no|off`) › `devkit.php` → `docker.enabled`. An empty `KCODE_DOCKER` counts as unset. Any other value ends the process with exit code `2` and `Invalid KCODE_DOCKER: Expected 1, true, yes, on, 0, false, no or off.`, also beside a flag (since 1.15.0; earlier releases ignored it).

`--untrusted`, before a literal `--`, or `KCODE_UNTRUSTED=1` selects the untrusted startup mode (since 1.4.0). `bin/kcode` evaluates it before it loads the autoloader, `composer.json` or `devkit.php`: every invocation except exactly `kcode security:doctor` is refused with exit code `2`, including `--help` and `--version`. `security:doctor` prints the trust mode and runs no check; it is answered at startup and is not a registered command. A `KCODE_UNTRUSTED` value other than `0`, `1` or empty is refused with exit code `2`. See the [CLI reference](../CLI.md) for the mode and [ADR-012](../adr/ADR-012-startup-trust-boundary.md) for its limits.

Exit codes: `0` is success. A command that runs one tool returns the exit status of that tool, and `127` when the binary of that tool is not found (§6.2). `analyse` and `format` return the highest status among the tools they ran, and `quality` returns `1` when any tool failed. An unknown command returns `1` (§4.1). So does an uncaught exception, except in the commands that end with `2` for it (§6.1).

## 3. Command registry

### 3.1 Available commands

| Command | Description | Tools Invoked | Toolchain prepared |
|---|---|---|---|
| `init` | Generate `.kcode/` and install the toolchain | composer | — |
| `migrate` | Remove Docker scaffolding, QA `require-dev`, root configs; rewrite scripts | None (filesystem + composer.json + devkit.php) | — |
| `test` | Run PHPUnit tests | phpunit | yes |
| `analyse` | Run static analysis | phpstan, psalm | yes |
| `cs:fix` | Fix code style | php-cs-fixer | yes |
| `rector` | Run Rector refactoring | rector | yes |
| `security` | Vulnerability scanning | composer audit | container only |
| `quality` | Full pipeline (§7) | cs-fixer, phpstan, psalm, config-providers (since 1.12.0), phpunit | yes |
| `format` | Apply formatting | cs-fixer, rector | yes |
| `run` | Run any toolchain binary (since 1.2.0) | `.kcode/vendor/bin/<binary>`, `vendor/bin/<binary>` | yes |
| `up` | Start the PHP container (since 1.2.0) | docker compose | — |
| `down` | Stop and remove the containers (since 1.2.0) | docker compose | — |
| `shell` | Interactive shell in the container (since 1.2.0) | docker compose exec | — |
| `exec` | Any command in the container (since 1.2.0) | docker compose exec | — |
| `ps` | Container state (since 1.2.0) | docker compose | — |
| `logs` | Container logs (since 1.2.0) | docker compose | — |
| `clean` | Remove build artifacts | None (filesystem only) | — |

Version 1.3.0 adds the shared commands, and 1.12.0 `config:providers`:

| Command | Toolchain prepared |
|---|---|
| `complexity` | yes |
| `secret:scan` | container only |
| `sbom` | container only |
| `config:providers` (since 1.12.0) | container only |
| `coverage:evidence` | yes |
| `evidence` | no; host Python only |

The [shared checks and evidence guide](../EVIDENCE.md) describes their arguments.

"Toolchain prepared" refers to §4.4.

Since 1.4.0, `bin/kcode` also registers `assure`, `security:sca`, `security:scan`, `security:image`, `security:dast`, `security:dependencies`, `security:release` and the `docs:*` commands. `Application` prepares neither the toolchain nor the container for them; `assure` calls `Devkit::prepareToolchain()` itself before it runs its controls. The [CLI reference](../CLI.md) owns their options and exit codes, and [Documentation sources and verification](../DOCUMENTATION.md) describes the `docs:*` commands.

Since 1.5.0, `bin/kcode` also registers `agent:skill` and `mcp`. `Application` prepares neither the toolchain nor the container for them: `agent:skill` prints the bundled Agent Skill, and `mcp` runs each of its tools as a child of the same launcher, which prepares what that command needs. [AI agents](../AI-AGENTS.md) describes them.

Since 1.6.0, `bin/kcode` also registers `spec:check` and `docs:examples:run`. `Application` prepares neither the toolchain nor the container for `spec:check`, and with `--json` it does not reroute the output of attached processes, since the command starts none: the command reads the project when it executes, so a project it cannot read gives an incomplete result instead of an error before the command. For `docs:examples:run`, which runs the examples where the project's code runs, it prepares only the container. The [CLI reference](../CLI.md#specification-conformance) owns the options and exit codes of `spec:check`, and [Documentation sources and verification](../DOCUMENTATION.md#running-the-examples) those of `docs:examples:run`.

Since 1.7.0, `bin/kcode` also registers `perf:audit` and `perf:cachegrind`, which run where the project's PHP runs. `Application` prepares the toolchain and the container for `perf:audit`, whose scanner reads nikic/php-parser from `.kcode/vendor`, and only the container for `perf:cachegrind`. The [CLI reference](../CLI.md#performance) owns their options and exit codes, and [SPEC-015](SPEC-015-performance-audit-and-evidence.md) their contract.

Since 1.9.0, `bin/kcode` also registers `adoption:review`, and since 1.10.0 `perf:profile`. `Application` prepares neither the toolchain nor the container for them: `adoption:review` reads the scenario and the evidence it is given, and `perf:profile` samples a script with the PHP of the host and refuses container mode. [Adoption review](../ADOPTION-REVIEW.md) and the [CLI reference](../CLI.md#performance) describe them.

### 3.2 Command-specific options

#### `init`

| Option | Effect |
|---|---|
| `--config` | Scaffold a `devkit.php` override file in the project root |
| `--skip-install` | Generate configs only (no `composer install` in `.kcode/`) |
| `--lock` | Copy `.kcode/composer.lock` to `devkit.lock` after installing (since 1.2.0) |

#### `test`

| Option | Effect |
|---|---|
| `--coverage` | Enable HTML coverage report in `.kcode/build/coverage/` |
| `--suite=Name` | Run only the named test suite |
| All other arguments | Passed through to PHPUnit |

#### `migrate`

| Option | Effect |
|---|---|
| `--dry-run` or `--check` | Show findings without making changes |
| `-n` or `--no-interaction` | Apply all removals without prompting |
| `--keep-configs` | Keep root tool configs (KaririCode Specification §31) and offer to set `'root_configs' => true` in `devkit.php` (since 1.2.1); superseded tool configs are still removed (since 1.2.0) |

#### `up` / `down` / `shell` / `exec` / `ps` / `logs` (since 1.2.0)

| Command | Arguments |
|---|---|
| `up` | `--build` forces an image rebuild |
| `down` | `--volumes` / `-v` also removes volumes |
| `shell` | optional shell binary (default `sh`) |
| `exec` | `<command> [arguments...]`, optionally after `--`; exit code is the command's |
| `ps`, `logs` | passed to `docker compose ps` / `docker compose logs` |

#### `run` (since 1.2.0)

`kcode run <binary> [arguments...]` — `<binary>` is a name, never a path. Exit code 127 when it exists in neither `.kcode/vendor/bin/` nor `vendor/bin/`.

#### `clean`

Without an option, `clean` removes `.kcode/build/` and creates it again. `--all` removes the whole `.kcode/` directory (since 1.2.0).

#### `cs:fix`

| Option | Effect |
|---|---|
| `--check` or `--dry-run` | Check-only mode (no modifications) |
| All other arguments | Passed through to PHP-CS-Fixer |

#### `rector`

| Option | Effect |
|---|---|
| `--fix` or `--apply` | Apply changes (default is dry-run preview) |
| All other arguments | Passed through to Rector |

#### `quality`

No command-specific option other than `--json`. Runs the pipeline of §7: `cs-fixer --dry-run → phpstan → psalm → config-providers → phpunit`. Unavailable tools are skipped automatically.

#### `--json` (since 1.5.0)

`test`, `analyse`, `cs:fix`, `rector` and `quality` accept `--json` and consume it: the command prints one JSON report instead of the human output, with the exit code it returns without the flag, and passes its other arguments to the tools as before (§5.1). `spec:check` and `docs:examples:run` (since 1.6.0), and `perf:audit` and `perf:cachegrind` (since 1.7.0), accept it too and print their own documents. `kcode --help --json` reports which commands accept it, and the [CLI reference](../CLI.md#json-output) describes the documents.

## 4. Dispatch architecture

### 4.1 Application router

`Command\Application` maps command names to `AbstractCommand` instances:

```text
argv → strip script name → match command → help, or prepare (§4.4) → execute(Devkit, arguments) → exit code
```

Unknown commands produce exit code 1 with a help suggestion.

When the arguments of a command hold `--help` or `-h` before a literal `--`, `Application` calls `help()` on the command instead of preparing and executing it, and returns `0` (since 1.5.0). `help()` prints `Usage: ` followed by `usage()`, a blank line and `description()`; a command overrides `usage()` with its synopsis, or `help()` when it has more to show. A command whose `forwardsArguments()` returns `true` (`run`, `exec`, `evidence`) takes the flag only as its first argument, and hands a later one to the program it runs.

### 4.2 Argument parsing

`AbstractCommand` provides parsing utilities consumed by subclasses:

| Method | Purpose | Example |
|---|---|---|
| `hasFlag($args, ...$flags)` | Boolean flag detection | `hasFlag($args, '--coverage')` |
| `option($args, $key, $default)` | Key-value extraction | `option($args, 'suite')` → `'Unit'` |
| `positional($args)` | Non-flag arguments | Filters out all `--*` prefixed args |
| `passthrough($args, $consume)` | Forward remaining args | Strips consumed flags, passes rest |

### 4.3 Passthrough pattern

Commands consume their own flags and forward everything else to the underlying tool:

```php
// illustrative: an excerpt, not a program
// CsFixCommand
$dryRun = $this->hasFlag($arguments, '--check', '--dry-run');  // consume
$passthrough = $this->passthrough($arguments, ['--check', '--dry-run']);  // strip consumed
$result = $devkit->run(QualityTool::CsFixer, [...$extraArgs, ...$passthrough]);  // forward rest
```

This allows users to pass tool-native flags without KaririCode Devkit needing to enumerate all possibilities:

```bash
kcode test --filter=testSpecificMethod
kcode cs:fix --check --using-cache=no
```

`analyse` forwards its arguments unchanged to both PHPStan and Psalm, and `format` to both PHP-CS-Fixer and Rector, so pass them only options that both tools accept.

### 4.4 Toolchain preparation (since 1.2.0)

Before a command whose `requiresToolchain()` is `true`, `Application` calls `Devkit::prepareToolchain()`; for `requiresContainer()` only (`security`, `secret:scan`, `sbom`, `config:providers`, `docs:examples:run`, `perf:cachegrind`), it calls `Devkit::prepareContainer()`. A non-zero result aborts the command with that exit code, or with `2` in the commands of §6.1 that end with it.

`prepareToolchain()` provisions KaririCode components and projects that already have `.kcode/` ([ADR-008](../adr/ADR-008-on-demand-provisioning.md)): regenerate stale configs, start the container in Docker mode, install a missing or stale toolchain, run `composer install` when `vendor/autoload.php` is missing. Regenerating the configs and each installation print one `⚙` line. `KCODE_NO_PROVISION` set to `1`, `true`, `yes` or `on` disables provisioning; `0`, `false`, `no`, `off` and an empty value leave it on, and any other value ends the process as a wrong `KCODE_DOCKER` does (§2), before any command runs (since 1.15.0; earlier releases ignored it). When a project is not provisioned and has no `.kcode/`, a hint to run `kcode init` is printed, except in container mode.

Since 1.4.0 the decision is `ProjectContext::$autoProvision` ([SPEC-001](SPEC-001-project-detection.md) §4.3.11) instead: `auto_provision` in `devkit.php` wins, then the presence of `devkit.php`, `devkit.lock` or `.kcode/`, then the `kariricode/` name prefix. `'auto_provision' => false` therefore disables provisioning even when `.kcode/` exists.

### 4.5 Environment variables (since 1.2.0)

| Variable | Effect |
|---|---|
| `KCODE_DOCKER` | Default for `--docker` / `--no-docker` (§2) |
| `KCODE_NO_PROVISION` | `1`, `true`, `yes` or `on` disables on-demand provisioning (§4.4) |
| `KCODE_DOCKER_BINARY` | Container CLI (default `docker`; for example `podman`) |
| `COMPOSER_BINARY` | Composer executable used on the host |
| `XDEBUG_MODE`, `XDEBUG_CONFIG`, `XDEBUG_SESSION` | Forwarded into the container for each exec |
| `KCODE_UNTRUSTED` (since 1.4.0) | `1` selects the untrusted startup mode (§2) |

## 5. Output formatting

### 5.1 Output streams

| Stream | Content |
|---|---|
| STDOUT | Info messages, tool output, banners |
| STDERR | Error messages, exception messages |

With `--json` (since 1.5.0), STDOUT carries the JSON document only. For a command that prepares the toolchain or the container, `Application` writes the provisioning messages and the output of the processes it attaches to STDERR; a command that prepares neither starts no process before it executes (§3.1).

### 5.2 ANSI formatting

| Method | Prefix | Color |
|---|---|---|
| `info()` | `✓` | Green (32) |
| `warning()` | `⚠` | Yellow (33) |
| `error()` | `✗` | Red (31) |
| `banner()` | Ruler + bold title | Cyan (36) + Bold (1) |
| `line()` | None | Default |

### 5.3 Banner format

```text
────────────────────────────────────────────────────────────   (cyan)
  KaririCode Devkit — Command Name                            (bold)
────────────────────────────────────────────────────────────   (cyan)
```

60-character ruler width. Title indented by 2 spaces.

## 6. Error handling

### 6.1 Command-level

`Application::run()` wraps each command execution in `try/catch`. Unhandled exceptions produce:

```text
✗ Exception message here
```

Exit code: 1. In these commands it is `2`, incomplete, for an unhandled exception and for a failed preparation (§4.4), so that `1` always says that a check found something: `complexity`, `secret:scan`, `sbom`, `config:providers`, `coverage:evidence`, `perf:audit`, `perf:cachegrind`, `perf:profile` and `docs:examples:run` (`AbstractCommand::failed()`, since 1.16.1; in 1.16.0 only `complexity` and `config:providers`).

### 6.2 Tool-level

When a tool binary is not found, `AbstractToolRunner::run()` returns a `ToolResult` with:

- `exitCode: 127`
- `stderr: 'Binary not found for "toolName".'`
- `success: false`

Commands that iterate over multiple tools (`analyse`, `quality`, `format`) skip unavailable tools and continue. Only `analyse` prints a warning for a skipped tool.

## 7. Quality pipeline execution order

The `quality` command delegates to `Devkit::quality()`, which executes tools in this fixed order:

```text
1. cs-fixer   (--dry-run --diff)
2. phpstan     (default args)
3. psalm       (default args)
4. config-providers  (since 1.12.0, when the source declares a provider)
5. phpunit     (default args)
```

`config-providers` is the check of `kcode config:providers`. It applies when a source file implements `ConfigProvider`; otherwise the report says that it does not apply ([ADR-035](../adr/ADR-035-declared-configuration-in-quality.md)).

**Rationale for order:** Style issues are cheapest to detect. Static analysis catches type errors before tests run. Tests are the most expensive operation and run last.

Results are aggregated into a `QualityReport` and the pipeline always completes all available tools (no fail-fast).
