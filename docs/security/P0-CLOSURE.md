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

## Follow-up after PR #32 merge

PR #32 was merged; head 41cdfc114886eea6ee8783dddc8e396935eb8fa1 passed CI run 48043812773 and Code Quality run 48043812821, including the full PHPUnit and PHAR smoke gates for that revision. Main at follow-up start: 8fda9ef2b1b8da1499c775135675e409baa63692. This is historical evidence, not proof of the new revision.

Follow-up implements measured protected source runs, explicit offline tool installation, Ed25519 detached signatures and local exclusive replay markers. See SPEC-015 for exact limitations. Three preflights executed locally with PHP 8.4.24: 24 + 28 + 30 = 82 checks passed. Full new-revision gates must pass. Remaining: process-tree isolation/cancellation/OS quotas, independently trusted Git identity and immutable snapshot, publisher/dependency authentication, key and anchor lifecycle, durable/distributed replay, real scanner/CLI integration, repository protections, private disclosure channel and host/Docker compatibility. The milestone remains open; the protected-host subset is not a general sandbox or security certification.

PR #33 initial head 06e7f924 passed the new preflight, dependency validation, Composer audit and Psalm. PHPStan reported two diagnostics (decoded signature type and repeated filesystem measurement incorrectly inferred pure); style reported one test file. Follow-up adds a nonempty signature guard, declares the filesystem measurement impure for static analysis, and applies the exact style diff. All three local preflights passed again (82 checks). No gate suppressed. New head CI remains to be verified.

## Owner authorization and authenticated acceptance

PR #33 head c585834 passed style and Psalm; PHPStan still rejected the repeated measurement condition. Replace both conditions with explicit assertMatches calls, retaining two fresh measurements. Introduce OwnerAuthorization and AuthorizedSecurityRun with separate owner and executor keys and protected single-consumption acceptance. Four local preflights passed: 24 + 28 + 30 + 18 = 100 checks (PHP 8.4.24, ext-sodium). New exact-revision CI remains pending. This narrows the authenticated-anchor gap; independent Git attestation, publisher trust, key lifecycle, process isolation, real provider/CLI integration and repository/disclosure setup remain open. See SPEC-016.

## Process containment and resource controls candidate

PR #33 head 0a673ee failed style in two authorization files; the exact reported formatting changes are included here. CgroupV2Executor and CgroupLimits add an explicit opt-in backend for a protected delegated Linux host; direct-child cancellation is added and the orchestrator rejects unavailable isolation. All five preflights passed locally, 114 checks (PHP 8.4.24). The five positive kernel checks were skipped: cgroup mount read-only, no delegated subtree. Full CI and real kernel acceptance remain pending. No sandbox, authenticated isolation selection, hostile-process containment or OS quota enforcement claim yet. See SPEC-017.

PR #33 head 7ca910b passed the preflight, dependency validation, Composer security audit and PHPStan in GitHub Actions. Psalm reported two missing Override attributes and style reported a blank line. Follow-up applies those exact changes. All five local preflights rerun successfully (114 checks; five positive kernel checks still skipped). No gates suppressed. Final revision CI remains to be inspected.

## Git snapshot identity

PR #33 head 2d2ea9b passed CI run 48047353222 and Code Quality run 48047353213. This is historical evidence, not final validation of the new code or positive kernel containment. GitSnapshotVerifier reconstructs SHA-1/SHA-256 Git trees of a protected export from file bytes; executeGitSnapshot and acceptGitSnapshot connect the independent commit/tree check to owner authorization and signed evidence. 26 additional checks against actual Git fixture repositories; six local preflights passed 140 checks in PHP 8.4.24 / Git 2.47.3. Five positive cgroup checks skipped. New CI pending. Protected export acquisition, commit signer trust, SHA-1 limitations, backend attestation, publisher authentication and key lifecycle remain open. See SPEC-018.

## Publisher-authenticated provisioning

PR #33 head 0204471 passed CI run 48048640517 and Code Quality run 48048640540. This is historical evidence, not validation of the new revision. PublisherManifest and PublishedToolProvisioner add explicit Ed25519 publisher assertions over the owner-approved artifact identity and platform before protected offline installation. 18 additional local checks, seven preflights totaling 158 checks in PHP 8.4.24 with ext-sodium. Five positive cgroup tests skipped. Independent publisher key binding, mandatory authenticated admission, upstream attestations and key lifecycle remain open. No real vendor keys used. See SPEC-019.
