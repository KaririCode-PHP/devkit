# ADR-032: Recipe digests of `kariricode.lock` are not generic API keys

**Status:** Accepted
**Date:** 2026-12-20

## Context

`kariricode.lock` records, for each installed recipe, the SHA-256 of every template it copied, as members
such as `"config/auth.php": "<64 hex digits>"`. The `generic-api-key` rule of Gitleaks 8.30.1 reports a
member when its key holds a word like `auth`, `key`, `secret`, `token`, `access` or `credential` and its
value has enough entropy. A hexadecimal SHA-256 always has. So every recipe file whose path holds one of
those words became a blocking finding: six in the applications admitted so far. The value is a public
digest of a public template, not a credential, and no review of the occurrence can change what the rule
matches. The defect is in the rule, not in the lock.

## Decision

The configuration that `security:scan` generates for Gitleaks adds one allowlist that holds only when all
of these hold at once (`condition = "AND"`):

- the rule is `generic-api-key` (`targetRules`);
- the file is named `kariricode.lock` (`paths`);
- the whole line is one JSON member whose key is a relative path with at least one `/` and whose value is
  exactly 64 lowercase hexadecimal digits (`regexTarget = "line"`).

## Consequences

- The six digests are no longer findings; no fingerprint is waived and no `.gitleaksignore` is used.
- A credential in `kariricode.lock` under any other key or in any other shape still blocks, and so does a
  path-to-digest line in any other file. Every other Gitleaks rule still applies to the excepted lines.
  `tests/gitleaks-recipe-digest-real.php` proves both with the pinned binary.
- The remaining risk is a credential written as exactly 64 lowercase hex digits under a path-shaped key of
  `kariricode.lock`. The recipe installer checks those digests against the template bytes, so such a value
  would not pass for a digest.
- The exception changes what the scanner detects, so it ships only in a release the maintainer approves
  ([ADR-029](ADR-029-release-from-a-signed-tag.md)).
