# ADR-033: Official exception contract in the standalone PHAR

**Status:** Accepted (unreleased)
**Date:** 2026-12-21
**Supersedes:** [ADR-002](ADR-002-zero-dependencies.md)

## Context

Specification 4.8.1 §8.4 requires components to implement the real
`KaririCode\Contract\Exception` families. The PHP-only dependency rule
prevented DevKit from doing so in both its Composer package and its PHAR.

## Decision

Allow only the official `kariricode/contract` package at runtime. Limit the
reviewed dependency to compatible patches in the 2.17 line. The release
SBOM records the exact version resolved by Composer. Bundle only the interfaces
DevKit uses, their parent, and the upstream license. Do not ship Composer's autoloader or the development
toolchain. The resulting PHAR runs without Composer or an external vendor
directory; building it requires Composer installation of the official package.

DevKit reserves codes 9600–9999 and 19400–19499 for these runtime and configuration failures.
Exception codes are independent of CLI exit codes. Keep the SPL parent of
a migrated failure to preserve existing catches. New exceptions use their
own named static constructors with fixed messages and codes; diagnostic
context is separate, and translated errors keep their cause.

Keep legacy constructors and factories for compatibility while moving
production throw sites to final subclasses with private constructors.
Preserve catch sites for the configuration and performance base types. An incomplete audit still fails closed; the absence of
findings must never substitute for a report.

## Verification

Run the Composer-installed adapter tests and the standalone PHAR contract test.
The latter loads the PHAR from a temporary directory without the repository's
vendor directory and checks a real throw site and its official family.
