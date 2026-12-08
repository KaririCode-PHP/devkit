# Adopt DevKit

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

Create meaningful tests, install project dependencies, run kcode init --config, review overrides and .gitignore, then kcode init --lock and kcode quality. Verify that the expected tests actually execute. Keep intentional root configs using root_configs.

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
kcode migrate --keep-configs    # Keep root tool configs (Spec V4.3.3 §31)
```

| Category | Items | Action |
|---|---|---|
| Docker scaffolding | `.docker/`, `docker/`, `docker-compose*.y(a)ml`, `compose.y(a)ml`, `Dockerfile`, `.dockerignore`, the legacy `.env.example` and Docker `Makefile` | Removed (`kcode up` replaces them) |
| QA tools in `require-dev` | PHPUnit, PHPStan (+ extensions), PHP-CS-Fixer, Rector, Psalm (+ PHPUnit plugin) | Removed (installed into `.kcode/vendor/`) |
| Superseded QA tools | PHP_CodeSniffer, PHP Insights, Security Checker, PHPMD, phpcpd, ECS | Removed |
| Test-support libraries | Mockery, Infection, ParaTest, prophecy-phpunit, bypass-finals | Moved to `devkit.php` → `tools` |
| Root configs | `phpunit.xml(.dist)`, `phpstan.neon(.dist)`, `.php-cs-fixer(.dist).php`, `rector.php`, `psalm.xml(.dist)` | Removed, or kept with `--keep-configs` (which enables `root_configs`) |
| Superseded configs | `phpcs.xml`, `phpinsights.php`, `phpmd.xml`, `ecs.php`, … | Removed |
| Caches | `.phpunit.cache`, `.phpstan`, `.php-cs-fixer.cache`, `.psalm`, `.phpcs-cache`, `coverage-report-html/` | Removed |
| Composer scripts | Calls to `phpunit`, `phpstan`, `psalm`, `php-cs-fixer`, `phpcs`, `rector`, `infection`, … | Rewritten to `kcode` commands |

`.env.example` and `Makefile` are removed only when they match the legacy Docker templates. composer.json keeps its indentation, and `"require-dev": {}` stays an object.

---


Do not remove application sidecars, fixtures or test-support libraries without checking consumers. --keep-configs keeps supported root tool configs, not every obsolete file. Reconcile composer.lock with a deliberate update, avoiding unrelated changes. Review scripts and autoloading.

For the unreleased shared quality tools, follow [migration sequencing](quality/shared-quality-migration.md): replace working scripts only after a verified release and parity checks.

## Independent adoption (Unreleased)

Symfony, Laravel and other Composer projects use the same adoption mechanism. Review framework-specific test bootstraps, extensions, dependencies and root configs before replacing existing tools. Choose `quality_profile => 'generic'` for neutral defaults or `quality_profile => 'kariricode'` for the historical policy, and explicitly set `auto_provision` where needed. A committed `devkit.lock` enables provisioning on a fresh checkout. Do not assume that an application can drop its QA dependencies without compatibility tests.
