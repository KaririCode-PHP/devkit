# SPEC-014: Security foundation orchestration

**Version:** 1.0
**Status:** Normative
**Date:** 2026-12-08 (revised 2026-12-10)

## 1. Purpose

This specification defines how KaririCode Devkit admits the owner documents of a security run and runs the configured providers through their adapters into one evidence document and one decision.

## 2. Scope

Covers `TrustedPolicyLoader`, `SecurityProviderAdapter`, `SecurityOrchestrator`, `ScannedSource` and `ExecutionPlan` in `src/Security/`. They exist since 1.4.0, except `ScannedSource` and `ExecutionPlan` (since 1.5.0): in 1.4.0 `run()` took their values as separate arguments.

This is an API for a trusted Linux host. It is not a command and not a sandbox. The commands that call the orchestrator are `kcode security:sca`, `security:scan`, `security:image` and `security:dast`; the guides under References describe them.

## 3. Owner documents

```php
// illustrative: an excerpt, not a program
public static function configuration(string $bytes, string $expectedDigest): SecurityConfiguration

public static function policy(string $bytes, string $expectedDigest): SecurityPolicy
```

The owner supplies the bytes of each document, at most 65536, and an expected SHA-256 that was authenticated independently. `TrustedPolicyLoader` checks the bytes against that digest before it parses them, and a mismatch raises `InvalidArgumentException` with the message `Owner document integrity check failed.`

The configuration follows [SPEC-008](SPEC-008-security-configuration.md). The policy document is exactly the compact canonical JSON object with its keys in the order `minimum_blocking_severity`, `schema_version`, without whitespace and without a trailing newline:

```json
{"minimum_blocking_severity":"high","schema_version":"1.0"}
```

There is no lookup in the checkout, no override from the environment and no merging. A digest computed from the same untrusted bytes is not authentication.

`TrustedPolicyLoader::authorization()` admits the authorization document of the authorized application scan in the same way ([Opt-in advanced checks](../security/ADVANCED-CHECKS.md)).

## 4. Adapters

```php
interface SecurityProviderAdapter
{
    public function id(): string;
    public function arguments(): array;
    public function normalize(BoundedResult $result): array;
}
```

An adapter is code that is trusted independently. It is never loaded from the target of the scan. It names a configured provider, supplies the arguments only, never the executable, and interprets a completed process according to the protocol of its provider. It has to throw on output that is invalid, incomplete or not recognized, and it must not drop findings silently. No generic meaning of a non-zero exit code is assumed.

The adapters of real tools are `ComposerAuditAdapter`, `PsalmTaintAdapter`, `GitleaksAdapter`, `SemgrepAdapter`, `TrivyImageAdapter` and `ZapDastAdapter`.

## 5. Run

```php
// illustrative: an excerpt, not a program
public function run(SecurityConfiguration $configuration, SecurityPolicy $policy, ScannedSource $source, ExecutionPlan $plan): ScanResult
```

`ScannedSource` holds what the caller declares about the source: `revision`, `sha256` and `dirty`. `ExecutionPlan` holds what the run executes: `directory`, `adapters` and `environment`, which defaults to an empty one.

`run()` raises `InvalidArgumentException` unless the host is Linux, the directory of the plan is the canonical absolute path of an existing directory, and its adapters are a list of at most 64 adapters, each naming a configured provider once.

For a valid plan the orchestrator:

1. Generates a fresh run id of 32 hexadecimal characters and computes the scope of the run ([SPEC-011](SPEC-011-security-evidence.md)).
2. Runs the adapters one after another, in the order of their ids. It takes the path, the version, the pin and the limits of each provider from the owner configuration, and it starts the executable through `PinnedProviderExecutor` ([SPEC-007](SPEC-007-provider-admission.md), [SPEC-006](SPEC-006-bounded-provider-execution.md)) in the directory of the plan. The child receives the environment of the plan and nothing else: the default is an empty environment. For configuration 1.1, the owner transport is authoritative: the orchestrator refuses conflicting proxy or TLS overrides and supplies only explicit lowercase proxy variables to the official Composer audit providers. Other providers receive no proxy variables. The 1.1 plan accepts only the explicit host launcher variables `PATH`, `HOME`, `COMPOSER_HOME` and `COMPOSER_ROOT_VERSION`; proxy variables are derived exclusively from owner policy. Audit manifests that disable secure HTTP or TLS, or override CA paths, are refused.
3. Records one report for each adapter, with the status of the table below. The orchestrator assigns the identity of the report, and the policy checks the origin of each finding ([SPEC-010](SPEC-010-security-policy-engine.md)).
4. Creates the evidence, computes its SHA-256 and verifies the evidence it created.

| Result of the provider | Status | Findings |
|---|---|---|
| Admission denied | `unavailable` | None |
| Outcome `timeout` | `timeout` | None |
| Outcome `completed`, and `normalize()` returns | `complete` | What `normalize()` returns |
| Any other outcome, arguments that are not a list of strings without NUL bytes, or any exception | `error` | None |

The orchestrator never calls `normalize()` after a denial, a timeout or an execution that did not complete. An exception becomes `error` without its text, because the text can hold a secret.

`run()` returns a `ScanResult` (since 1.16.1; an array before that): the run id, the declared source, the canonical bytes of the evidence with their SHA-256, the reports the evidence holds and the recomputed policy decision.

## 6. Limits

- A required provider without an adapter cannot yield a pass, and an unknown or duplicate adapter is refused.
- An exception from the validation of the plan, from the creation of the evidence or from its verification is a result that does not pass at the boundary of the caller.
- The verification inside `run()` is a consistency check. Independent verification still requires a digest and a context that are trusted from outside.
- The revision, the source digest and the dirty state are supplied by the caller. The measurement of the source and a store against replay are not implemented.
- There is no deadline for the whole run, no isolation of the process tree, no authenticated proof of a publisher and no safe execution of untrusted code.
- The caller has to provide a protected installation of each tool, a trusted implementation of each adapter and a trusted target directory. Nothing is provisioned implicitly, and no adapter is loaded from the target.

## 7. Acceptance

```bash
php tests/security-regression.php
php tests/security-orchestrator.php
```

Both scripts need a trusted Linux host with PHP 8.4 or newer. `tests/security-orchestrator.php` covers the admission of the owner documents and their digest mismatch, invalid policy documents, a clean run, the missing, unknown and duplicate adapter, blocking and failing providers, the timeout, the output overflow, the wrong pin and cancellation.

The CI workflow runs both scripts together with PHPUnit, static analysis, the style check and the PHAR build. The PHPUnit tests of the commands run the orchestrator with stand-in executables:

```bash
php bin/kcode test --filter='SecurityScaCommandTest|SecurityScanCommandTest'
```

## 8. References

- [SPEC-005](SPEC-005-security-foundation.md): the requirements of the foundation and its limits.
- [Unified security scan](../security/SECURITY-SCAN.md): `kcode security:scan`, its providers, the owner documents and the environment the tools receive.
- [Composer security provider](../security/COMPOSER-PROVIDER.md): `kcode security:sca`.
- [Opt-in advanced checks](../security/ADVANCED-CHECKS.md): `kcode security:image` and `kcode security:dast`.
- [Foundation scope record](../security/P0-CLOSURE.md): the approved scope of the foundation and what it excludes.
