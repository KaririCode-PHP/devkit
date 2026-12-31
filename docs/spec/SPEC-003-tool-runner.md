# SPEC-003: Tool Runner Abstraction and Process Execution

**Version:** 1.15.0
**Status:** Normative
**Date:** 2025-02-28 (revised 2026-12-28)
**Author:** Walmir Silva

## 1. Purpose

This specification defines the tool runner contract, process execution model, binary resolution strategy, and result capture semantics.

## 2. Architecture

```text
┌──────────────┐     ┌──────────────────┐     ┌────────────────┐
│   Command    │────▸│  Devkit (facade)  │────▸│  ToolRunner    │
│              │     │                  │     │  (interface)    │
└──────────────┘     └──────────────────┘     └───────┬────────┘
                                                      │
                                              ┌───────▾────────┐
                                              │ AbstractTool-   │
                                              │ Runner (base)   │
                                              └───────┬────────┘
                                                      │ delegates
                                              ┌───────▾────────┐
                                              │ ProcessExecutor │
                                              │ (proc_open)     │
                                              └───────┬────────┘
                                                      │ returns
                                              ┌───────▾────────┐
                                              │   ToolResult    │
                                              │ (value object)  │
                                              └────────────────┘
```

## 3. `ToolRunner` contract

```php
interface ToolRunner
{
    public function tool(): QualityTool;
    public function isAvailable(): bool;
    public function run(array $arguments = []): ToolResult;
}
```

### 3.1 Behavioral requirements

| Method | Requirement |
|---|---|
| `tool()` | Returns the tool it runs; its value is the stable, unique name used as registry key and in every report |
| `isAvailable()` | Returns `true` if and only if the binary can be resolved |
| `run()` | Always returns a `ToolResult` — never throws for tool failures |

### 3.2 Exception policy

`run()` must not throw exceptions for tool execution failures. All failure states are captured in `ToolResult`:

| Failure | ToolResult |
|---|---|
| Binary not found | `exitCode: 127, stderr: 'Binary not found...'` |
| Tool exits non-zero | `exitCode: N, stdout/stderr: tool output` |
| Process spawn failure | `exitCode: 127, stderr: 'Failed to spawn process...'` |

Exceptions are thrown for programming errors (e.g., a tool without a registered runner in `Devkit::run()`), since 1.16.1 for a binary that this user may not look for, or may neither run nor read (§5.3), and by `ConfigProvidersRunner` (§4.3) when it cannot write its script or read a source directory.

## 4. `AbstractToolRunner`

### 4.1 Template method pattern

Concrete runners implement `tool()` of the interface and two abstract methods:

```php
// illustrative: an excerpt, not a program
abstract protected function vendorBin(): string;
abstract protected function defaultArguments(): array;
```

The base class provides `isAvailable()` and `run()`:

```text
run(arguments) → binary() → [binary, ...defaultArguments(), ...arguments] → executor.execute()
```

### 4.2 Binary caching

```php
// illustrative: an excerpt, not a program
protected function binary(): ?string
{
    return $this->resolvedBinary ??= $this->executor->resolveBinary($this->vendorBin());
}
```

A resolved path is cached for the lifetime of the runner instance. A `null` result is not cached, so a binary that was not found is looked up again on the next call. `ComposerAuditRunner` overrides `binary()` and does not cache (§4.4).

### 4.3 Registered runners

| Runner | Tool Name | Vendor Binary | Default Args |
|---|---|---|---|
| `PhpUnitRunner` | `phpunit` | `vendor/bin/phpunit` | `--configuration ... --testdox --colors=always` |
| `PhpStanRunner` | `phpstan` | `vendor/bin/phpstan` | `analyse --configuration ... --no-progress --memory-limit=1G` |
| `CsFixerRunner` | `cs-fixer` | `vendor/bin/php-cs-fixer` | `fix --config ... --diff --ansi` |
| `RectorRunner` | `rector` | `vendor/bin/rector` | `process --config ... --dry-run --ansi` |
| `RectorApplyRunner` | `rector-apply` | `vendor/bin/rector` | `process --config ... --ansi` |
| `PsalmRunner` | `psalm` | `vendor/bin/psalm` | `--config ... --no-progress --show-info=false` |
| `ComposerAuditRunner` | `composer-audit` | `vendor/bin/composer` | `audit --format=plain --ansi` |
| `ConfigProvidersRunner` (since 1.12.0) | `config-providers` | None: `php` runs the script `kcode` bundles | One source directory that declares a provider for each run |

`...` stands for the absolute path of the configuration file selected in §4.5.

`ConfigProvidersRunner` implements `ToolRunner` directly. It is available when a source file implements `ConfigProvider`, and it reports the highest exit code of its runs ([ADR-035](../adr/ADR-035-declared-configuration-in-quality.md)).

### 4.4 `ComposerAuditRunner` override

Composer is typically global. On the host the runner overrides `binary()` to check the configured and the
global Composer before vendor ([ADR-023](../adr/ADR-023-path-search-without-a-shell.md)):

```text
1. COMPOSER_BINARY, when it names an executable (since 1.5.0)
2. Global PATH (ExecutableSearch::onPath('composer'))
3. Vendor binary (parent::binary())
```

This inverts the standard Tier 2 → Tier 3 order because `vendor/bin/composer` rarely exists. In container mode (since 1.2.0) the runner returns `composer` without any lookup, because Composer is on the PATH of the PHP container.

### 4.5 Configuration precedence (since 1.2.0, opt-in since 1.2.1)

`AbstractToolRunner::configFile($generated, ...$rootCandidates)` returns `.kcode/$generated` unless `ProjectContext::$rootConfigs` is `true` (`devkit.php` → `root_configs`); then it returns the first root candidate that exists, falling back to `.kcode/$generated` ([ADR-009](../adr/ADR-009-root-config-precedence.md)):

| Runner | Root candidates |
|---|---|
| `PhpUnitRunner` | `phpunit.xml`, `phpunit.xml.dist` |
| `PhpStanRunner` | `phpstan.neon`, `phpstan.neon.dist`, `phpstan.dist.neon` |
| `PsalmRunner` | `psalm.xml`, `psalm.xml.dist` |
| `CsFixerRunner` | `.php-cs-fixer.php`, `.php-cs-fixer.dist.php` |
| `RectorRunner`, `RectorApplyRunner` | `rector.php` |

### 4.6 Coverage driver probe (since 1.2.0)

PHPUnit runs no test when a coverage report is configured and no driver is loaded. `PhpUnitRunner::run()` appends `--no-coverage` when the PHP that runs the tests has neither PCOV (`pcov.enabled`) nor Xdebug with `coverage` in its mode, unless the arguments already contain `--coverage*` or `--no-coverage`. In container mode the probe executes inside the container.

## 5. `ProcessExecutor`

### 5.1 Process spawning

```php
// illustrative: an excerpt, not a program
proc_open($command, $descriptors, $pipes, $workingDirectory)
```

| Descriptor | Direction | Purpose |
|---|---|---|
| 0 (stdin) | `['pipe', 'r']` | Closed immediately (no interactive input) |
| 1 (stdout) | `['pipe', 'w']` | Captured, read concurrently with stderr (§5.5) |
| 2 (stderr) | `['pipe', 'w']` | Captured, read concurrently with stdout (§5.5) |

### 5.2 Timing

```php
$start = hrtime(true);
// ... process execution ...
$elapsed = (hrtime(true) - $start) / 1_000_000_000;
```

`hrtime(true)` returns nanoseconds as an integer. Division by 10^9 converts to seconds. Result is rounded to 3 decimal places (millisecond precision).

Since 1.6.0, `execute()` takes an optional time limit, `?int $timeoutSeconds`: at least 1 second, none when `null`. A command still running when the limit passes is killed with `SIGKILL`, the direct child only, and its `ToolResult` is `timedOut`, with exit code `124` and the output it wrote before (§6). In container mode the killed process is the `docker compose exec` client; what it started in the container ends on its own.

### 5.3 Binary resolution (three-tier)

See [ADR-004](../adr/ADR-004-binary-resolution.md) for full rationale.

```php
// illustrative: an excerpt, not a program
resolveBinary(string $vendorBin): ?string
```

| Tier | Check | Example Path |
|---|---|---|
| 1 | `$workingDirectory/.kcode/vendor/bin/$basename` | `/project/.kcode/vendor/bin/phpunit` |
| 2 | `$workingDirectory/$vendorBin` | `/project/vendor/bin/phpunit` |
| 3 | `ExecutableSearch::onPath($basename)`: the first executable of that name in an absolute directory of `PATH` | `/usr/local/bin/phpunit` |

Tier 1 is checked in both source and PHAR execution. The PHAR contains no QA binaries. Generic `run` checks only the two vendor directories, not PATH. A binary of tier 1 or 2 that this user may neither run nor read, or that a directory closed to this user may hide, is not reported as not found: `resolveBinary()`, and `isAvailable()` and `run()` of the runners with it, throw `UnreadableProjectFileException` with its path (since 1.16.1).

### 5.4 Container mode (since 1.2.0)

`ProcessExecutor` accepts an optional `ContainerRuntime`. When present:

- `execute()` and `passthru()` wrap commands as `docker compose --file <root>/.kcode/docker/compose.yaml --project-name kcode-<slug> exec -T [--user uid:gid] [--env XDEBUG_*] --workdir <root> php <command>` (`-T` is dropped for interactive sessions on a TTY);
- `ensureContainer()` runs `docker compose ps --status running --quiet php` and, when it prints nothing, `docker compose up --detach --wait`;
- `resolveBinary()` skips the global PATH tier, which does not exist inside the container.

`execute(..., inContainer: false)` / `passthru(..., inContainer: false)` run on the host (used for the compose commands themselves).

### 5.5 Output capture

`execute()` reads stdout and stderr concurrently (`stream_select()` on non-blocking pipes). Sequential reads deadlock as soon as a child fills the other pipe's buffer. `passthru()` attaches STDIN, STDOUT and STDERR directly.

### 5.6 Security

- No shell is started to find a binary: `ExecutableSearch` reads `PATH` itself and skips an empty or relative entry, which would name a directory of the project (since 1.5.0; before, `command -v` ran through `shell_exec()`).
- `proc_open()` accepts command as an array (no shell interpolation).

## 6. `ToolResult`

### 6.1 Structure

```php
// illustrative: an excerpt, not a program
final readonly class ToolResult
{
    public bool $success;

    public function __construct(
        public string $toolName,
        public int    $exitCode,
        public string $stdout,
        public string $stderr,
        public float  $elapsedSeconds,
        public bool   $timedOut = false,   // since 1.6.0
    );
}
```

### 6.2 Derived property

`$success = (0 === $exitCode && ! $timedOut)` — computed in constructor, immutable. A process stopped at its time limit (§5.2) has exit code `124` and never succeeds.

### 6.3 Combined output

```php
// illustrative: an excerpt, not a program
public function output(): string
```

Returns `trim(stdout + "\n" + stderr)`. Falls back to `'(no output)'` when both streams are empty.

## 7. `QualityReport`

### 7.1 Aggregation

```php
// illustrative: an excerpt, not a program
final readonly class QualityReport
{
    public bool  $passed;        // all results successful
    public float $totalSeconds;  // sum of elapsed times
    public int   $failureCount;  // count of failed results

    public function __construct(public array $results);
    public function failures(): array;  // filtered failed results
}
```

### 7.2 Pipeline semantics

The quality pipeline always completes all tools. `$passed` reflects the aggregate. Individual tool results are accessible via `$results` for detailed reporting.

## 8. Argument flow

Complete argument flow from CLI to tool binary:

```text
User CLI input:
  kcode test --coverage --suite=Unit --filter=testExample

↓ Application strips "test"

Command receives:
  ['--coverage', '--suite=Unit', '--filter=testExample']

↓ TestCommand processes

  extraArgs:    ['--coverage-html', '/project/.kcode/build/coverage', '--testsuite', 'Unit']
  passthrough:  ['--filter=testExample']   (--coverage and --suite=Unit consumed)

↓ Devkit::run(QualityTool::PhpUnit, allArgs)

Runner prepends the binary and its defaults:
  ['/project/.kcode/vendor/bin/phpunit', '--configuration', '/project/.kcode/phpunit.xml.dist',
   '--testdox', '--colors=always',
   '--coverage-html', '/project/.kcode/build/coverage', '--testsuite', 'Unit', '--filter=testExample']

↓ ProcessExecutor::execute()

proc_open() receives full command array
```
