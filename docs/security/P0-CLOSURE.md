# P0 engineering consolidation

Status: integrated candidate, NOT accepted for merge or release solely on this evidence.

Local PHP 8.4.24: existing preflight 24/24 and new orchestration preflight 28/28 passed in the same local source fixture. Production changes include explicit trusted adapter boundary and digest-anchored owner document loading. The orchestrator uses the production admission, execution, policy and evidence classes. Synthetic adapter only; no real scanner integration.

Previous PR head 45d81c62bc5cc0e48a352b925cbe5f0c99c35975: GitHub CI run 48041815802 and Code Quality run 48041815895 failed. Security integration preflight, project dependency validation and Composer audits passed. CS Fixer identified six files; PHPStan identified four diagnostics (read length, mixed key decoding, finding key type, iterable docblock). PHPUnit and PHAR were skipped after style failure. This consolidation addresses the reported diagnostics without suppressing checks. New exact-revision CI results are required before acceptance.

| Gate | Status |
|---|---|
| P0.1–2 threat/architecture | Documented; review pending |
| P0.3–4 startup trust | Refusal candidate; full source/PHAR compatibility pending |
| P0.5–6 process/resource controls | Linux direct-child bounded primitive; descendants, cancellation, OS quotas open |
| P0.7–8 toolchain | Pin integrity candidate; publisher authentication, protected installation, race resistance and provisioning open |
| P0.9 configuration | Anchored loader API; authenticated anchor distribution and schema parity open |
| P0.10–11 findings/policy | Integrated pure contracts; real provider mappings, applicability and exceptions open |
| P0.12 evidence | Orchestrated scope and canonical verification; trusted source measurement, signature and replay protection open |
| P0.13 CI | Hardened workflows; actual final CI, branch protection and release handoff open |
| P0.14 disclosure | Written policy; private channel and staffing unconfirmed |
| P0.15 regression | 52 local integrated checks across two scripts; full suite, analysis and PHAR pending |

Do not silently reduce the acceptance criteria to close the milestone. P1 may implement real adapters on this draft API, but no production-ready security claim is supported. No merge or release until maintainers review the remaining gates.

## Consolidation regression evidence

The da05bce revision passed the dependency-free preflights and PHPStan in GitHub Actions (runs 48043586422 / 48043586499). Psalm reported two additional diagnostics; style reported two files. The follow-up changes address the reported redundant cast, non-empty pattern type and exact style diff. No gate was suppressed. In the local PHP 8.4.24 fixture the previous isolated suites and both preflights were rerun against the integrated sources: 12 bounded execution + 14 executable pin + 41 configuration + 43 findings + 65 policy + 51 evidence + 24 integration + 28 orchestration = 278 checks. This is not the repository-wide PHPUnit suite. Both preflights passed again after the follow-up corrections. Final exact-revision CI must still be inspected.
