# Security engineering master roadmap — scope controlled

Status: P0 accepted in the reduced scope (merged PR #33, commit 4e01e9a1b00b8dc6a2b3db2ee89716b3fa408fe9). P1–P5 are planned, not implemented or released by this document. This roadmap supersedes the earlier expansive lists of work packages. Existing independent quality, architecture, mutation, evidence and documentation capabilities remain intact.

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

- [ ] **P1.1 — Composer Audit.** Reuse the existing audit runner where feasible; normalize the documented machine-readable advisory output and operational failures. Preserve legacy `kcode security`. Acceptance: real pinned tool fixture, clean/vulnerable/invalid/unavailable cases, exit-code semantics and documented usable CLI path.
- [ ] **P1.2 — Toolchain dependency audit.** Reuse P1.1 for the existing resolved toolchain lock; report project versus tooling scope separately. Missing required lock is not a pass. Acceptance: distinguish scopes and missing/malformed locks without a second dependency engine.
- [ ] **P1.3 — Psalm taint.** Integrate the existing Psalm tool's taint analysis and normalize source/sink findings. Acceptance: labeled vulnerable and safe PHP examples and failed-tool cases; report unsupported flows.
- [ ] **P1.4 — Gitleaks.** Integrate a pinned external executable, redacted metadata only, with explicit scan scope. Acceptance: synthetic secret/nonsecret fixture, no raw secret in terminal or exported reports, nonzero/error differentiation.
- [ ] **P1.5 — Semgrep.** Integrate a pinned CLI and a small reviewed PHP ruleset for complementary SAST; no custom rules platform. Acceptance: labeled positive/negative PHP fixtures, stable rule identity, explicit coverage and error handling.
- [ ] **P1.6 — Unified security run and reporting.** Reuse existing CLI conventions, finding/policy/evidence model; one run selects configured providers and produces readable summary plus JSON and SARIF 2.1.0. Define stable exit semantics and optional provider selection. Acceptance: clean, blocking, missing required and malformed-output runs; schema/serialization checks for supported contracts; sanitize output, preserve legacy commands. Provide one small opt-in CI example.
- [ ] **P1.7 — Detection regression.** Maintain a bounded labeled corpus for supported PHP patterns, dependency advisories and secrets; record observed precision/recall by relevant detector and known blind spots. Acceptance: representative end-to-end fixtures, host/PHAR and existing CI; validate Docker only where supported, document limitations. No arbitrary corpus expansion or invented numerical guarantee.

Conditional (not exit requirements):
- [ ] **P1.C1 — OSV adapter.** Only if a documented advisory ecosystem/coverage gap remains after Composer Audit and the maintainer approves. Reuse the same report contract; no custom vulnerability database.
- [ ] **P1.C2 — Baselines and expiring exceptions.** Only if actual adoption evidence demonstrates need and maintainer approves. Exact finding identity, rationale, owner and expiration; never waive operational failures.

Exit: five required detection scopes (Composer project, toolchain, Psalm, Gitleaks, Semgrep) runnable through supported CLI, normalized output, correct policy outcomes, safe disclosure, labeled regressions and existing gates green. Explicitly state which providers need optional installation. No custom SAST engine, advisory database, autofix platform, incremental engine, or additional scanner catalog. No P1 requirement to solve general taint analysis or cover every CWE.

## P2 — Software Supply Chain Assurance

Goal: dependency inventory and verifiable release integrity using standards and upstream mechanisms.

- [ ] **P2.1 — SBOM accuracy.** Extend the existing CycloneDX generator only to close measured gaps in dependency edges, runtime/dev/toolchain scope, identifiers and unresolved data. Acceptance: schema validation, fixture graph and explicit unknowns; reuse existing lock reader.
- [ ] **P2.2 — Dependency/license review.** Report available license metadata and P1 vulnerabilities by scope; identify unknown license data without asserting legal compliance. Acceptance: mixed/unknown license and vulnerable dependency fixtures.
- [ ] **P2.3 — Release integrity and provenance.** Reuse existing checksums, release gates and standard upstream attestation/signature verification (such as GitHub artifact attestations or Sigstore where supported). Acceptance: exact source/artifact identity, tamper rejection, missing/unavailable evidence not green when required, documented verification command. Use externally managed trust roots; report unsupported environments. No homegrown signing.
- [ ] **P2.4 — Supply-chain report and release gate.** Reuse P1 normalized findings and existing evidence exports; verify an actual nonpublishing candidate and its release admission result. Acceptance: positive/negative artifact fixtures, readable remediation and existing CI.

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

Next: P1.1 only. See [P0 closure](P0-CLOSURE.md), [architecture](SECURITY-ARCHITECTURE.md) and [regression](SECURITY-REGRESSION.md).

## Status

| ID | Status | Evidence |
|---|---|---|
| P1.1 | Validated locally; acceptance pending CI on the exact revision | [Composer security provider](COMPOSER-PROVIDER.md): real Composer 2.8.0–2.11.3 on PHP 8.4.21, source and PHAR, 2026-12-08 |

Every other item is pending. A checkbox is ticked only after its acceptance criteria and the existing gates pass on the exact revision.
