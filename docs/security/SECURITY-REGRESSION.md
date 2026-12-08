# Security regression and acceptance

## Dependency-free integration preflight

Run on Linux with PHP 8.4+ from a trusted source checkout:

```bash
php tests/security-regression.php
```

The fixture explicitly trusts the running PHP binary for testing, executes only fixed synthetic code, maps exact fixture output in a test-only adapter, then passes reports through the production configuration, admission, execution, findings, policy and evidence classes. It does not test a real scanner protocol, publisher authenticity or isolated execution of untrusted checkout code. The pin computed from PHP_BINARY is for the fixture only, never a production trust strategy.

The preflight runs before Composer installation in the existing CI quality job. It must fail nonzero on any failed check; no additional workflow is introduced. The script uses explicit checks rather than PHP assert settings.

Local validation: PHP 8.4.24, 24/24 checks passed using byte-identical copies of all 14 src/Security classes from the preceding PR revision. Cases cover successful synthetic scan, high and unknown severity, malformed output, nonzero exit, stderr error, timeout, combined output cap, wrong pin, missing and duplicate reports, deduplication conflicts, changed evidence, forged decision and different run identity. The script itself was syntax-checked. This is not a full repository checkout, full PHPUnit run or PHAR integration.

## Closure gates

| Workstream | Remaining acceptance |
|---|---|
| Startup trust | Full source/PHAR sentinel tests, trusted host/Docker regression, safe declarative inspection |
| Execution | Descendant containment, cancellation and OS resource controls or explicit unsupported policy |
| Toolchain | Authenticated pins, protected provisioning and race-resistant admission |
| Configuration | Authenticated loading, precedence and strict schema/runtime equivalence |
| Findings and policy | Real provider adapters, origin mapping, safe disclosure, applicability and authorized exceptions |
| Evidence | Trusted source measurement, authenticated external anchor and replay controls |
| CI/release | Actual workflow runs, repository protection review, artifact handoff |
| Disclosure | Verify private channel, confidential fallback and maintainer responsibility |
| Regression | Full PHPUnit, PHPStan, Psalm, style, PHAR and compatibility validation |

Do not mark P0 complete or publish a security-certified release on this preflight alone. Record actual results, source revision and unresolved blockers. P1 integration requires a reviewed end-to-end provider contract, not only fixture success.

## Orchestrator integration

Run `php tests/security-orchestrator.php` in addition to the original preflight. Local 28/28 orchestration checks plus 24/24 original checks passed; see [P0 closure](P0-CLOSURE.md). Both scripts execute before Composer in the existing CI job.

## Protected foundation controls

Run `php tests/security-closure.php` with Linux PHP 8.4+ and ext-sodium. 30 local checks passed; includes file/mode changes, wrong expected measurement, changed scan source, signature and key mismatch, replay, wrong tool pin and unsafe destination. The two earlier preflights passed in the same execution sequence (82 total). This does not replace full CI. See SPEC-015.

Run `php tests/security-authorization.php` with Linux PHP 8.4+ and ext-sodium. The 18-check preflight covers owner and executor key separation, signed inputs, signature and context verification, replay and authentic failed results. All four preflights passed locally (100 checks); full CI remains necessary.

Run `php tests/security-isolation.php` for 14 baseline checks. Five additional kernel checks require an explicitly delegated, dedicated KCODE_TEST_CGROUP_ROOT; absence prints SKIP. The local read-only cgroup mount prevented positive kernel testing. The five local preflights passed 114 checks; see [SPEC-017](../spec/SPEC-017-cgroup-resource-containment.md).

Run `php tests/security-git-snapshot.php` on Linux with PHP 8.4+, ext-sodium and Git at /usr/bin/git supporting SHA-256 repositories. 26 additional checks compare the verifier with real Git fixtures. Six local preflights passed 140 checks; five positive cgroup checks remain skipped without delegation. See SPEC-018.

Run `php tests/security-publisher.php` on Linux PHP 8.4+ with ext-sodium. 18 new checks cover publisher/key/provider/version/platform/digest substitution, signature validation, artifact tampering and authenticated offline provisioning. Seven local preflights passed 158 checks; five positive cgroup tests remain skipped. See SPEC-019.
