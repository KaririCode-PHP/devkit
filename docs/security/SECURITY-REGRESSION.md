# Security regression and acceptance

Run from a trusted Linux source checkout with PHP 8.4+:

```bash
php tests/security-regression.php
php tests/security-orchestrator.php
```

These dependency-free integration preflights run before Composer in the existing CI quality job and fail nonzero on any failed check. They use synthetic providers, real direct subprocesses and the production config, admission, execution, finding, policy and evidence contracts. The pin computed from PHP_BINARY is for tests only. They do not validate a real scanner, hostile-process isolation, publisher identity or general redaction.

Local reduced-tree PHP 8.4.24: 24 foundation + 32 orchestration = 56 checks passed. Includes invalid documents and digests, clean/blocking findings, malformed output, missing/duplicate controls, timeout, output overflow, cancellation, wrong pins, forged decision, and changed evidence context.

The essential acceptance criteria are in [P0 closure](P0-CLOSURE.md). Existing full CI and Code Quality gates (including PHPUnit, PHPStan, Psalm, style and PHAR) must pass on the exact closing revision. No additional workflow, skipped gate or assertion of release readiness. P1 integrates actual scanner protocols, CLI and sanitized reports with provider-specific regressions. External isolation and standard supply-chain verification are separate future capabilities, not custom infrastructure requirements. Repository protection and disclosure channel confirmation remain maintainer responsibilities.

P1.1 candidate: `php tests/security-composer.php` adds 24 protocol/pinned subprocess checks (80 total across the three local preflights). Existing CI includes a real Composer smoke and PHAR command help. See [Composer provider](COMPOSER-PROVIDER.md); local fixture tests do not establish real-tool compatibility.
