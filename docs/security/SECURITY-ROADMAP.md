# Security engineering master roadmap — scope controlled

Status: P0 accepted in the reduced scope (merged PR #33, commit 4e01e9a1b00b8dc6a2b3db2ee89716b3fa408fe9). P1 is accepted (P1.1–P1.7). P2 is accepted (P2.1–P2.4). P3–P5 are planned. Nothing here is released; the [status table](#status) holds the evidence. This roadmap supersedes the earlier expansive lists of work packages. Existing independent quality, architecture, mutation, evidence and documentation capabilities remain intact.

## Scope-control contract

- Each numbered checkbox below is a bounded deliverable. An implementation PR names exactly the IDs it addresses. Do not create additional IDs, subphases or mandatory prerequisites without explicit maintainer approval.
- Prefer existing DevKit APIs and mature external tools. No custom scanner, parser, cryptographic protocol, Git engine, package manager, sandbox, trust service or portal backend when an existing capability suffices. Only the bounded P4 experiment permits new analysis logic.
- No new mandatory core dependencies, infrastructure, network service, command family, or breaking API/CLI change without explicit approval. Docker stays optional. Keep the core framework-independent.
- Conditional items are not mandatory: record the stated trigger, measured need and maintainer go/no-go before implementing. A rejected or unmet conditional trigger does not prevent phase closure.
- A defect preventing an agreed acceptance criterion may be fixed within its ID; an unrelated enhancement goes into a deferred backlog, not the current phase.
- Before a PR, state the user-facing benefit, existing implementation to reuse, smallest proposed change, acceptance fixtures and out-of-scope items. Prefer one focused PR per coherent batch; local regression first, existing CI gates unchanged. No new workflow for each item.
- Every required item needs positive, negative and operational-error tests where applicable; fail closed for required controls. Preserve legacy behavior, no raw secrets in exported reports, record exact tested revision and tool versions. Distinguish findings, unavailable controls and execution failures. Do not claim measured coverage, performance or certification without evidence.
- Close a phase when its required checkboxes and exit gate pass; do not invent further closure phases. If evidence is unavailable, record the blocker and do not declare that gate passed. Conditional work may be explicitly deferred without blocking closure. No arbitrary percentage/test-count target.

## P1 — Security Detection Engineering

Goal: useful, actionable vulnerability findings through the existing orchestrator, not new infrastructure.

- [x] **P1.1 — Composer Audit.** Reuse the existing audit runner where feasible; normalize the documented machine-readable advisory output and operational failures. Preserve legacy `kcode security`. Acceptance: real pinned tool fixture, clean/vulnerable/invalid/unavailable cases, exit-code semantics and documented usable CLI path.
- [x] **P1.2 — Toolchain dependency audit.** Reuse P1.1 for the existing resolved toolchain lock; report project versus tooling scope separately. Missing required lock is not a pass. Acceptance: distinguish scopes and missing/malformed locks without a second dependency engine.
- [x] **P1.3 — Psalm taint.** Integrate the existing Psalm tool's taint analysis and normalize source/sink findings. Acceptance: labeled vulnerable and safe PHP examples and failed-tool cases; report unsupported flows.
- [x] **P1.4 — Gitleaks.** Integrate a pinned external executable, redacted metadata only, with explicit scan scope. Acceptance: synthetic secret/nonsecret fixture, no raw secret in terminal or exported reports, nonzero/error differentiation.
- [x] **P1.5 — Semgrep.** Integrate a pinned CLI and a small reviewed PHP ruleset for complementary SAST; no custom rules platform. Acceptance: labeled positive/negative PHP fixtures, stable rule identity, explicit coverage and error handling.
- [x] **P1.6 — Unified security run and reporting.** Reuse existing CLI conventions, finding/policy/evidence model; one run selects configured providers and produces readable summary plus JSON and SARIF 2.1.0. Define stable exit semantics and optional provider selection. Acceptance: clean, blocking, missing required and malformed-output runs; schema/serialization checks for supported contracts; sanitize output, preserve legacy commands. Provide one small opt-in CI example.
- [x] **P1.7 — Detection regression.** Maintain a bounded labeled corpus for supported PHP patterns, dependency advisories and secrets; record observed precision/recall by relevant detector and known blind spots. Acceptance: representative end-to-end fixtures, host/PHAR and existing CI; validate Docker only where supported, document limitations. No arbitrary corpus expansion or invented numerical guarantee.

Conditional (not exit requirements):
- [ ] **P1.C1 — OSV adapter.** Only if a documented advisory ecosystem/coverage gap remains after Composer Audit and the maintainer approves. Reuse the same report contract; no custom vulnerability database.
- [ ] **P1.C2 — Baselines and expiring exceptions.** Only if actual adoption evidence demonstrates need and maintainer approves. Exact finding identity, rationale, owner and expiration; never waive operational failures.

Exit: five required detection scopes (Composer project, toolchain, Psalm, Gitleaks, Semgrep) runnable through supported CLI, normalized output, correct policy outcomes, safe disclosure, labeled regressions and existing gates green. Explicitly state which providers need optional installation. No custom SAST engine, advisory database, autofix platform, incremental engine, or additional scanner catalog. No P1 requirement to solve general taint analysis or cover every CWE.

## P2 — Software Supply Chain Assurance

Goal: dependency inventory and verifiable release integrity using standards and upstream mechanisms.

- [x] **P2.1 — SBOM accuracy.** Extend the existing CycloneDX generator only to close measured gaps in dependency edges, runtime/dev/toolchain scope, identifiers and unresolved data. Acceptance: schema validation, fixture graph and explicit unknowns; reuse existing lock reader.
- [x] **P2.2 — Dependency/license review.** Report available license metadata and P1 vulnerabilities by scope; identify unknown license data without asserting legal compliance. Acceptance: mixed/unknown license and vulnerable dependency fixtures.
- [x] **P2.3 — Release integrity and provenance.** Reuse existing checksums, release gates and standard upstream attestation/signature verification (such as GitHub artifact attestations or Sigstore where supported). Acceptance: exact source/artifact identity, tamper rejection, missing/unavailable evidence not green when required, documented verification command. Use externally managed trust roots; report unsupported environments. No homegrown signing.
- [x] **P2.4 — Supply-chain report and release gate.** Reuse P1 normalized findings and existing evidence exports; verify an actual nonpublishing candidate and its release admission result. Acceptance: positive/negative artifact fixtures, readable remediation and existing CI.

Conditional: **P2.C1** reproducible-build comparison, VEX or workflow scanner integration only after a concrete release requirement or measured gap and maintainer approval; select only the justified capability, not a bundled mandatory program.

Exit: valid SBOM, scoped dependency/license visibility, standard integrity/provenance verification on a supported reference environment and tested release admission. No package registry, private CA, key lifecycle, provenance server, invented SLSA certification, or custom package installer. Do not publish a release solely to satisfy a test.

## P3 — Advanced Security Engineering

Goal: applicable infrastructure/configuration and authorized runtime checks, using external isolation.

- [ ] **P3.1 — Configuration checks.** Reuse Semgrep or another existing ruleset for a small, documented set of PHP configuration and CI/Dockerfile risks. Acceptance: safe/unsafe/malformed fixtures, no duplicate scanning rules or fabricated findings.
- [ ] **P3.2 — Container scan.** Integrate one mature external image scanner (e.g. Trivy, subject to tool evaluation) for explicitly selected images, only on applicable projects. Acceptance: pinned fixture image/reference, vulnerability and unavailable-tool behavior, no mandatory Docker or daemon access for noncontainer projects.
- [ ] **P3.3 — Authorized application check.** Integrate one established DAST tool (e.g. OWASP ZAP) against an explicitly authorized disposable local HTTP/API fixture, using user-managed isolation. Acceptance: scope restriction, bounded execution, safe negative case, no unintended external target, actionable report. No automatic active scan on ordinary quality runs.

Conditional: **P3.C1** framework-specific profiles or property/fuzz checks only on a documented consumer need and approval. Prefer existing framework tooling and test runners. Do not expand supported frameworks by default.

Exit: three applicable capabilities tested against controlled reference fixtures, opt-in and explicit authorization for active checks, no mandatory infrastructure on ordinary PHP projects. No internal DAST/fuzz engine, sandbox, cgroup service, Kubernetes operator, security monitoring platform or broad penetration-testing suite.

## P4 — Semantic Security Research

Goal: demonstrate whether KaririCode Parser provides a measurable complementary advantage; research is not a required production dependency.

- [ ] **P4.1 — Baseline and gap.** Use the P1 corpus and existing Psalm/Semgrep results; identify one narrowly defined PHP analysis gap. Acceptance: reproducible missed/incorrect cases and measured baseline. If no useful gap exists, record no-go and close research without further implementation.
- [ ] **P4.2 — Bounded experiment (only if P4.1 identifies a gap).** Reuse KaririCode Parser as an optional adapter; implement at most one narrowly defined analysis/control for that gap, with a fixed fixture set. Any expansion requires explicit approval. Acceptance: known positive/negative/unsupported cases; no invented completeness.
- [ ] **P4.3 — Comparative evaluation and decision.** Compare correctness (precision/recall for the chosen cases) and elapsed time/resource usage against the P1 baseline on the same corpus/environment. Promote only with demonstrable additional detection value and acceptable measured cost agreed before implementation; otherwise retain research notes and remove or isolate the experiment.

Exit: documented reproducible go/no-go decision; no mandatory production integration or numerical marketing target. No new parser, compiler, general-purpose CFG/DFG framework, custom full taint engine, or open-ended academic program.

## P5 — Unified Engineering Assurance

Goal: unify existing DevKit engineering capabilities rather than build a second platform.

- [ ] **P5.1 — Unified plan and run.** Compose existing quality, security, architecture, performance and evidence controls through current CLI/orchestration mechanisms. Project-owned selection and thresholds; reuse existing provider contracts. Acceptance: selected required controls execute or explicitly fail, optional/unsupported controls visible, legacy commands unchanged.
- [ ] **P5.2 — Minimal profiles and policy.** Provide Fast and Standard presets as declarative defaults, plus project overrides; no separate profile engine. Acceptance: deterministic selected controls, explicit effective policy and no hidden active scans. Strict/custom settings may be expressed through project configuration.
- [ ] **P5.3 — Unified evidence and export.** Reuse canonical security evidence and existing quality/knowledge export; expose one versioned local machine-readable summary for CI and independent portal consumers. Acceptance: revision/context, per-control status, results and integrity validation; missing/inconsistent inputs fail required gates. No new portal implementation.
- [ ] **P5.4 — Consumer acceptance.** Validate a representative standalone Composer library and an independent PHP application (e.g. Symfony or Laravel fixture) with host/PHAR and supported optional Docker paths. Measure runtime overhead on the agreed fixtures, publish adoption guide and limitations; existing full CI green.

Exit: one practical unified workflow, two reusable profiles, one evidence/export contract and two independent consumer validations. No new SaaS, dashboard/portal backend, federation service, compliance certification engine, organization-wide policy server, or mandatory telemetry.

## Definition of done for all phases

The required items above (including any explicit applicability/no-go conditions) are the only phase exit criteria. Record exact commit, tests actually executed, current limitations and whether an optional capability was deferred. The existing PHPUnit, PHPStan, Psalm, style, PHAR, dependency and security gates stay active. Never call untested infrastructure supported or a passing scan proof of security. Scope changes require explicit maintainer approval and a roadmap edit before implementation. No release is implied by a green PR.

Next: P3.1. See [P0 closure](P0-CLOSURE.md), [architecture](SECURITY-ARCHITECTURE.md) and [regression](SECURITY-REGRESSION.md).

## Status

A checkbox is ticked only after the acceptance criteria and the existing gates pass on the exact
revision. "Validated locally" means the listed tests passed on the working tree of the pull request;
it is not acceptance.

| ID | Status | Evidence |
|---|---|---|
| P1.1 | Accepted | PR #35, merge commit `da81ca45d69c5c1aa9a7620f720856e97764325f`. CI run 48059394672 and Code Quality run 48059394565 on the PR revision `3221c0405922509b3f23ef54570d87fa6131cb67`; CI run 48059893664 and Code Quality run 48059893726 on the merge commit; all green. Real Composer 2.8.0–2.11.3 on PHP 8.4.21, source and PHAR, 2026-12-08. Limitations: [Composer security provider](COMPOSER-PROVIDER.md#limitations). |
| P1.2 | Accepted | PR #36, merge commit `f722a55d810db9c352963d6011c3e67eafb75021`. CI run 48079911237 and Code Quality run 48079911453 on the PR revision `30d77e3ef43f9dd633cd7bc00804747fdf4d71ee`; CI run 48080724553 and Code Quality run 48080724909 on the merge commit; all green. `security:sca --scope=toolchain` and the `composer-audit-toolchain` provider. 22 real-tool checks with each of ten Composer releases from 2.8.0 to 2.11.3, through the PHAR and inside `php:8.4-cli`. See [Composer security provider](COMPOSER-PROVIDER.md#project-and-toolchain-scope). |
| P1.3 | Accepted | Same pull request, commits and runs as P1.2. `psalm-taint` provider. Psalm 6.0.0 and 6.21.4; labeled vulnerable, safe and unsupported flows; refusals for unreliable source. See [Unified security scan](SECURITY-SCAN.md#psalm-taint-analysis-psalm-taint). |
| P1.4 | Accepted | Same pull request, commits and runs as P1.2. `gitleaks` provider. Gitleaks 8.25.0 and 8.30.1; synthetic secrets and lookalikes; no secret in any output. See [Unified security scan](SECURITY-SCAN.md#gitleaks-gitleaks). |
| P1.5 | Accepted | Same pull request, commits and runs as P1.2. `semgrep` provider with eight shipped rules. Semgrep 1.188.0; labeled positive and negative cases. See [Unified security scan](SECURITY-SCAN.md#semgrep-semgrep). |
| P1.6 | Accepted | Same pull request, commits and runs as P1.2. `kcode security:scan`: summary, evidence JSON and SARIF 2.1.0 validated against the official schema; exit codes 0, 1 and 2; `--only`; opt-in CI example. See [Unified security scan](SECURITY-SCAN.md). |
| P1.7 | Accepted | Same pull request, commits and runs as P1.2. Labeled corpus and 35-check real-tool regression through the source launcher and the PHAR; observed precision and recall, blind spots, versions and timings in [Security regression and acceptance](SECURITY-REGRESSION.md#p13-to-p17--unified-scan-and-detection-regression). The unified scan is host-only: the DevKit container is refused. |
| P2.1 | Accepted | PR #37, merge commit `eb14bc4cb0cf759a6d22870cbfe545a08c69852e`. CI run 48090303367 and Code Quality run 48090303556 on the PR revision `949695d6e8c4116f05a327c817827a47452e62bb`; CI run 48110666323 and Code Quality run 48110666459 on the merge commit; all green. `kcode sbom`: dependency edges, runtime/development/toolchain scope, package URLs, source references, explicit unresolved requirements and toolchain coverage. Gaps measured on the reference project of `tests/Fixtures/sbom` before the change: document rejected by the official CycloneDX 1.5 schema, no dependency edge, development and toolchain packages indistinguishable, unresolved requirement and missing toolchain lock not stated. 12 generator tests; SBOMs of the reference project, an audited project and this repository validated against the official schema with `jsonschema` 4.25.1, source launcher and PHAR, PHP 8.4.21, and in CI on PHP 8.4.28, 2026-12-08. See [Supply-chain assurance](SUPPLY-CHAIN.md#dependency-inventory-kcode-sbom). |
| P2.2 | Accepted | Same pull request, commits and runs as P2.1. `kcode security:dependencies`: license state and `composer-audit` / `composer-audit-toolchain` findings by scope, from the SBOM and scan evidence. 33 command tests, 44 inventory-reader tests and 13 review tests; 14-check real-tool regression with Composer 2.8.12 and 2.11.3 through the source launcher and the PHAR, PHP 8.4.21, and in CI with Composer 2.11.3 on PHP 8.4.28, 2026-12-08. No license policy and no legal conclusion; limits in [Supply-chain assurance](SUPPLY-CHAIN.md#limits-of-the-review). |
| P2.3 | Accepted | PR #38, merge commit `38d65020433d0967977722c51384b263f685ebc8`. CI run 48125408424 and Code Quality run 48125408414 on the PR revision `e2bb996c7c229009b4f6f61be48dcb9810e46df4`; CI run 48126392711 and Code Quality run 48126392767 on the merge commit; all green. `kcode security:release`, controls `artifact-integrity` and `provenance`: the artifact against its `sha256sum` checksum, and its GitHub artifact attestation verified by a pinned GitHub CLI against the trust roots Sigstore and GitHub publish, then compared with the expected repository, revision, ref and workflow. Mechanism chosen: GitHub artifact attestations (`actions/attest` 4.2.2, `gh attestation verify`); DevKit holds no key and no trust root. Real GitHub CLI 2.106.1 on the public attestation of its own release archive (`tests/Fixtures/provenance`): valid, modified artifact, other repository, other workflow, other revision, changed signature, no bundle and unpinned CLI, through the source launcher and the PHAR, PHP 8.4.21, 2026-12-08. 39 verification tests with a stand-in CLI. On the merge commit, CI attested the candidate PHAR (SHA-256 `b0221a2494da16b6c9f2dcbfba832f9733964d5089e5a8986c1e39f76c4d7462`, 251,506 bytes) with `actions/attest` 4.2.2, and the pinned GitHub CLI verified the attestation for revision `38d65020433d0967977722c51384b263f685ebc8`, ref `refs/heads/main`, signer workflow `.github/workflows/ci.yml` and a GitHub-hosted runner. Outside Linux the control is incomplete (`unsupported-platform`); an attestation from a self-hosted runner, from GitHub Enterprise Server or signed by a reusable workflow of another repository is not admitted. The release workflow attests and verifies the release PHAR; that path runs only with a release and has not run. No SLSA level is claimed. See [Supply-chain assurance](SUPPLY-CHAIN.md#how-provenance-is-verified). |
| P2.4 | Accepted | Same pull request, commits and runs as P2.3. `kcode security:release` as the release gate: the five controls, one result with exit code 0, 1 or 2, a fixed remediation sentence for each reason, and a JSON report with a schema. 65 admission tests, 62 command tests and 4 workspace tests; 14 real-tool release checks in `tests/supply-chain-real.php` (27 checks in all, 28 with `--spdx`) with Composer 2.8.12 and GitHub CLI 2.106.1, source launcher and PHAR, every report valid against `docs/schema/release-admission-1.0.schema.json`. In CI run 48126392711 the attested candidate of the merge commit was admitted (exit 0) with the evidence of both dependency audits (SHA-256 `5b1c558b5540ab72cd9b65fbbaf0b3d739579b50df42b56bee3b85ced7e7ba21`, no finding) and an SBOM of 94 development and 94 toolchain packages; with one byte appended it was rejected (`artifact-integrity:sha256-mismatch`, `provenance:not-verified`), with another expected revision it was incomplete (`provenance:revision-mismatch`, `security-scan:evidence-revision-mismatch`) and without evidence it was incomplete (`security-scan:evidence-missing`). The same four cases passed for the merge revision of the pull request in CI run 48124137840 (PR revision `5b497eac67223dff41a4b22744b7e7042a16fa3b`). Nothing was published: release workflow runs 48126532933 and 48127481796 built and verified a candidate and skipped attestation and publication. Limits in [Supply-chain assurance](SUPPLY-CHAIN.md#limits-of-the-release-admission). |

Optional installation: Gitleaks and Semgrep are not installed by DevKit. Psalm comes with the DevKit
toolchain and Composer with the project. The GitHub CLI that `security:release` runs is not installed
by DevKit either. P1.C1, P1.C2 and P2.C1 are not implemented: no trigger was recorded and no approval
was requested.

Every item not listed is pending.
