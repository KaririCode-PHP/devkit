# KaririCode Devkit — Documentation Index

Documentation for the **kariricode/devkit** package — the framework-independent PHP engineering toolchain.

---

## User handbook

See [task-oriented guides](README.md) for configuration, CLI, Docker, CI, evidence, mutation, adoption and troubleshooting.

## Architecture Decision Records

| ADR | Title | Status |
|---|---|---|
| [ADR-001](adr/ADR-001-phar-distribution.md) | PHAR-Based Distribution Strategy | Accepted |
| [ADR-002](adr/ADR-002-zero-dependencies.md) | Zero External Dependencies in Core | Accepted |
| [ADR-003](adr/ADR-003-config-generation.md) | Configuration Generation Over Manual Configuration | Accepted |
| [ADR-004](adr/ADR-004-binary-resolution.md) | Three-Tier Binary Resolution Strategy | Accepted |
| [ADR-005](adr/ADR-005-kariricode-directory.md) | Centralized `.kcode/` Directory Convention | Accepted |
| [ADR-006](adr/ADR-006-immutable-value-objects.md) | Immutable Value Objects for Tool Results | Accepted |
| [ADR-007](adr/ADR-007-container-runtime.md) | Container Runtime Generated into `.kcode/docker/` | Accepted |
| [ADR-008](adr/ADR-008-on-demand-provisioning.md) | On-Demand Toolchain Provisioning for a Global `kcode` | Accepted |
| [ADR-009](adr/ADR-009-root-config-precedence.md) | Root-Level Tool Configs Take Precedence (opt-in since 1.2.1) | Accepted, amended |

| [ADR-010](adr/ADR-010-consumer-independence.md) | Framework-independent adoption and quality profiles | Proposed |
| [ADR-011](adr/ADR-011-security-architecture.md) | Security assurance and provider boundaries | Proposed |
| [ADR-012](adr/ADR-012-startup-trust-boundary.md) | Explicit pre-autoload trust boundary | Proposed |
| [ADR-013](adr/ADR-013-bounded-provider-execution.md) | Bounded provider execution | Proposed |
| [ADR-014](adr/ADR-014-pinned-provider-admission.md) | Pinned provider admission | Proposed |
| [ADR-015](adr/ADR-015-declarative-security-configuration.md) | Declarative security configuration | Proposed |
| [ADR-016](adr/ADR-016-normalized-security-findings.md) | Normalized security findings | Proposed |
| [ADR-017](adr/ADR-017-fail-closed-security-policy.md) | Fail-closed security policy | Proposed |
| [ADR-018](adr/ADR-018-security-evidence-integrity.md) | Canonical security evidence integrity | Proposed |
| [ADR-019](adr/ADR-019-ci-security-hardening.md) | CI and release security hardening | Proposed |

## Specifications

| Spec | Title | Version |
|---|---|---|
| [SPEC-001](spec/SPEC-001-project-detection.md) | Project Detection and Configuration Merging | 1.2.1 |
| [SPEC-002](spec/SPEC-002-cli-interface.md) | CLI Command Interface and Execution Pipeline | 1.2.1 |
| [SPEC-003](spec/SPEC-003-tool-runner.md) | Tool Runner Abstraction and Process Execution | 1.2.1 |

| [SPEC-004](spec/SPEC-004-documentation-inventory.md) | Documentation inventory | Existing |
| [SPEC-005](spec/SPEC-005-security-foundation.md) | Security foundation and acceptance contracts | Draft 0.16 |
| [SPEC-006](spec/SPEC-006-bounded-provider-execution.md) | Bounded provider execution | Draft 0.1 |
| [SPEC-007](spec/SPEC-007-provider-admission.md) | Pinned provider admission and provisioning protocol | Draft 0.1 |
| [SPEC-008](spec/SPEC-008-security-configuration.md) | Declarative security configuration | Draft 0.1 |
| [SPEC-009](spec/SPEC-009-security-finding.md) | Normalized security finding | Draft 0.1 |
| [SPEC-010](spec/SPEC-010-security-policy-engine.md) | Security policy engine | Draft 0.1 |
| [SPEC-011](spec/SPEC-011-security-evidence.md) | Canonical security evidence | Draft 0.1 |
| [SPEC-012](spec/SPEC-012-ci-security-hardening.md) | CI and release security hardening | Draft 0.1 |
| [SPEC-013](spec/SPEC-013-security-regression-and-disclosure.md) | Security regression and vulnerability disclosure | Draft 0.1 |
| [SPEC-014](spec/SPEC-014-security-orchestration.md) | Security foundation orchestration | Draft 0.1 |
| [SPEC-015](spec/SPEC-015-protected-foundation-controls.md) | Protected foundation controls | Draft 0.1 |
| [SPEC-016](spec/SPEC-016-owner-authorized-security-run.md) | Owner-authorized security runs | Draft 0.1 |
| [SPEC-017](spec/SPEC-017-cgroup-resource-containment.md) | Optional cgroup resource containment | Draft 0.1 |
| [SPEC-018](spec/SPEC-018-git-snapshot-verification.md) | Git snapshot verification | Draft 0.1 |
| [SPEC-019](spec/SPEC-019-publisher-authentication.md) | Publisher-authenticated offline provisioning | Draft 0.1 |

## Security engineering

- [Literature and standards](research/SECURITY-LITERATURE-REVIEW.md)
- [Tool evaluation](research/SECURITY-TOOL-BENCHMARK.md)
- [PHP benchmark protocol](research/PHP-SECURITY-RESEARCH.md)
- [Threat model](security/THREAT-MODEL.md)
- [Architecture](security/SECURITY-ARCHITECTURE.md)
- [Policy and evidence](security/SECURITY-POLICY.md)
- [Supply chain](security/SUPPLY-CHAIN.md)
- [Master roadmap](security/SECURITY-ROADMAP.md)
- [Security policy](../SECURITY.md)
- [Vulnerability response](security/VULNERABILITY-RESPONSE.md)
- [Security regression and acceptance](security/SECURITY-REGRESSION.md)

## Standards

| Document | Description |
|---|---|
| [README Standard](README-STANDARD.md) | The README layout and the GitHub About every KaririCode repository follows |

## Quick Navigation

| Document | Description |
|---|---|
| [README](../README.md) | Installation, usage, CLI reference, architecture |
| [BUILDING.md](BUILDING.md) | PHAR compilation, troubleshooting, release automation |
| [CHANGELOG](../CHANGELOG.md) | Release history and migration notes |
| [composer.json](../composer.json) | Package definition and Composer scripts |
| [Makefile](../Makefile) | Build automation (`make help` for all targets) |
| [ci.yml](../.github/workflows/ci.yml) | Quality pipeline on push/PR |
| [code-quality.yml](../.github/workflows/code-quality.yml) | Security, PHPStan, CS-Fixer via kcode CLI |
| [release.yml](../.github/workflows/release.yml) | Automated PHAR release on tag push |

[P0 engineering consolidation](security/P0-CLOSURE.md)
