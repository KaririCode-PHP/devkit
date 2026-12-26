# ADR-037: Explicit OpenGrep rule provider

**Status:** Proposed
**Date:** 2026-12-26

## Context

Specification 4.10.0 candidate §24.2 and E-098 permit a separately admitted
alternative to Semgrep. Valid PHP 8.4 asymmetric visibility currently yields
an incomplete Semgrep scan. A parser failure cannot be treated as a pass.

## Decision

Keep the existing adapter and rule files. Select the executable report
contract explicitly through an enum; preserve the default Semgrep API.
OpenGrep 2.2.0 alone is eligible for the new provider IDs. The owner pins
the verified executable. Both scopes retain explicit file arguments and
the exact existing rules. OpenGrep reports must enumerate the exact scope,
with no duplicates, errors or skipped rules. Its ignored findings remain
findings even when its process exits zero. The policy, not the engine's
exit code, determines whether the reported findings block.

## Consequences

No fallback or implicit installation is allowed. The alternative remains
unreleased until the adversarial corpus, normal gates and candidate CI
pass. This is conformance to the shipped rules, not general scanner
equivalence. Full admission requires all applicable §24.2 checks.
