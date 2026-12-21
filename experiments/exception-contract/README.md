# Experimental exception contract audit

This development-only audit checks a static subset of KaririCode
Specification 4.8.1 §8.4. It does not change the PHAR, enforce a
repository-wide gate, replace conformance tests, or claim ARFA admission.

## Layout

| Path | Purpose |
| --- | --- |
| [`bin/audit-exception-contract.php`](bin/audit-exception-contract.php) | Runs the static review without loading the audited project. |
| [`tests/fixtures/ExceptionConstruction.php`](tests/fixtures/ExceptionConstruction.php) | Positive and negative controls for AST name resolution. |
| [`evidence/2026-12-21/repository-baseline.json`](evidence/2026-12-21/repository-baseline.json) | Dated observations tied to repository revisions; not an allowlist. |

Run from a DevKit checkout with development dependencies installed:

```sh
php experiments/exception-contract/bin/audit-exception-contract.php vendor/autoload.php src
```

Exit 0 means no direct generic SPL throw was observed. Exit 1 means at
least one was found. Exit 2 means a missing source or parse failure.
The JSON also identifies named factory parameters that need a human
review. A parameter name alone does not prove the caller writes the
error message. A zero finding count does not establish §8.4 conformance.

To verify the fixture, run the same entry point against its source directory:

```sh
php experiments/exception-contract/bin/audit-exception-contract.php \
  vendor/autoload.php experiments/exception-contract/tests/fixtures
```

Expect exit 1, exactly two diagnostics for direct SPL throws and no parse
errors. The local type, named construction and rethrow are not flagged.

## Initial observations

The baseline pins 17 default branches and covers 1,345 PHP files, all
parsed. On DevKit main at `3086c044`, the audit found 297 direct SPL
throws, including 13 in the Composer audit adapter. None were found in
the other 16 scanned revisions. There are 23 candidate factory
parameters across 8 repositories. The fixture demonstrates correct
handling of native aliases, fully qualified names, project types,
named constructors and rethrows.

## Migration boundary

Use the actual KaririCode Contract error families, with a fixed
registered code, a private constructor, and named construction at the
throw site. Keep the CLI exit status and external tool exit status
separate from the exception code. Preserve fail-closed results and
existing catch behavior while migrating callers. The standalone DevKit
PHAR currently bundles no runtime vendor dependencies; run a PHAR
build and installed-consumer smoke before admitting a packaging change.
Do not redefine or copy Contract interfaces locally. Remove deprecated
public compatibility APIs only in their declared major release.

No exception family conversion or production behavior is included here.
