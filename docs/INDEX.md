# Technical index

The architecture decisions, specifications and security engineering documents
of KaririCode Devkit. Task-oriented guides start at the [handbook](README.md).

## Architecture decision records

An accepted ADR is not edited: a revised decision is recorded in a new ADR.

| ADR | Title | Status |
|---|---|---|
| [ADR-001](adr/ADR-001-phar-distribution.md) | PHAR-Based Distribution Strategy | Accepted, superseded in part |
| [ADR-002](adr/ADR-002-zero-dependencies.md) | Zero External Dependencies in Core | Superseded by ADR-033 |
| [ADR-003](adr/ADR-003-config-generation.md) | Configuration Generation Over Manual Configuration | Accepted, amended |
| [ADR-004](adr/ADR-004-binary-resolution.md) | Three-Tier Binary Resolution Strategy | Accepted, amended in 1.1.2, 1.2.0 and 1.5.0 |
| [ADR-005](adr/ADR-005-kariricode-directory.md) | Centralized `.kcode/` Directory Convention | Accepted, amended in 1.2.0 |
| [ADR-006](adr/ADR-006-immutable-value-objects.md) | Immutable Value Objects for Tool Results | Accepted |
| [ADR-007](adr/ADR-007-container-runtime.md) | Container Runtime Generated into `.kcode/docker/` | Accepted, amended |
| [ADR-008](adr/ADR-008-on-demand-provisioning.md) | On-Demand Toolchain Provisioning for a Global `kcode` | Accepted, amended in 1.4.0 |
| [ADR-009](adr/ADR-009-root-config-precedence.md) | Root-Level Tool Configs Take Precedence | Accepted, amended in 1.2.1 |
| [ADR-010](adr/ADR-010-consumer-independence.md) | Framework-independent adoption and quality profiles | Accepted |
| [ADR-011](adr/ADR-011-security-architecture.md) | Evidence-driven security architecture | Accepted |
| [ADR-012](adr/ADR-012-startup-trust-boundary.md) | Explicit startup trust boundary | Accepted |
| [ADR-013](adr/ADR-013-bounded-provider-execution.md) | Bounded provider execution | Accepted |
| [ADR-014](adr/ADR-014-pinned-provider-admission.md) | Pinned provider admission | Accepted |
| [ADR-015](adr/ADR-015-declarative-security-configuration.md) | Declarative security configuration | Accepted |
| [ADR-016](adr/ADR-016-normalized-security-findings.md) | Normalized security findings | Accepted |
| [ADR-017](adr/ADR-017-fail-closed-security-policy.md) | Fail-closed security policy evaluation | Accepted |
| [ADR-018](adr/ADR-018-security-evidence-integrity.md) | Canonical security evidence and independent verification | Accepted |
| [ADR-019](adr/ADR-019-ci-security-hardening.md) | CI and release security hardening | Accepted, amended |
| [ADR-020](adr/ADR-020-agent-integration.md) | Agent integration through the CLI, agent instructions and an MCP server | Accepted |
| [ADR-021](adr/ADR-021-devkit-gates-itself.md) | The devkit runs its own gates on itself | Accepted, amended |
| [ADR-022](adr/ADR-022-coverage-of-launcher-processes.md) | The coverage counts the launcher processes the tests start | Accepted, amended |
| [ADR-023](adr/ADR-023-path-search-without-a-shell.md) | Tools are found on PATH without a shell | Accepted |
| [ADR-024](adr/ADR-024-specification-manifest.md) | kcode reads the KaririCode Specification from its manifest | Accepted, amended |
| [ADR-025](adr/ADR-025-documentation-examples-run.md) | kcode runs the PHP examples of the documentation | Accepted |
| [ADR-026](adr/ADR-026-devkit-meets-the-specification-gate.md) | The devkit meets the gate of the specification it checks | Accepted, amended |
| [ADR-027](adr/ADR-027-performance-engineering-architecture.md) | A performance rule needs a measurement that proves it | Accepted, amended |
| [ADR-028](adr/ADR-028-performance-rules-from-the-specification.md) | kcode takes its performance rules and the defaults of its gate from the specification | Accepted |
| [ADR-029](adr/ADR-029-release-from-a-signed-tag.md) | A release is published from a signed tag that GitHub verifies, with its SBOM | Accepted, amended |
| [ADR-030](adr/ADR-030-hot-path-complexity-entries.md) | A complexity baseline entry kept for a hot path lives as long as its lane | Accepted |
| [ADR-031](adr/ADR-031-native-stack-sampling.md) | Collect native PHP stacks through an Excimer provider | Accepted |
| [ADR-032](adr/ADR-032-recipe-digests-are-not-generic-api-keys.md) | Recipe digests of `kariricode.lock` are not generic API keys | Accepted |
| [ADR-033](adr/ADR-033-official-exception-contract.md) | Official exception contract in the standalone PHAR | Accepted |
| [ADR-034](adr/ADR-034-promote-the-admitted-phar.md) | A release publishes the PHAR admitted by main CI | Accepted |
| [ADR-035](adr/ADR-035-declared-configuration-in-quality.md) | `kcode quality` checks declared configuration | Accepted |
| [ADR-036](adr/ADR-036-owner-governed-composer-transport.md) | Owner-governed Composer audit transport | Accepted |
| [ADR-037](adr/ADR-037-explicit-opengrep-rule-provider.md) | Explicit opt-in OpenGrep report contract | Proposed |
| [ADR-038](adr/ADR-038-official-release-security-floor.md) | Enforce the official release security floor | Proposed |
| [ADR-039](adr/ADR-039-asvs-component-minima.md) | ASVS component minima and expected repository | Accepted |
| [ADR-040](adr/ADR-040-first-party-cognitive-complexity.md) | First-party cognitive-complexity measurement | Accepted, amended |
| [ADR-041](adr/ADR-041-public-valkey-catalog-provenance.md) | Classify exact verified public Valkey catalog provenance | Accepted, in 1.14.2 |
| [ADR-042](adr/ADR-042-compatibility-promise.md) | What a version number of kcode promises | Accepted, amended |
| [ADR-043](adr/ADR-043-pwned-passwords-range-query.md) | A Pwned Passwords range query is not a stored password hash | Accepted, amended |
| [ADR-045](adr/ADR-045-php-types-are-internal.md) | The PHP types of kcode are internal | Accepted |
| [ADR-046](adr/ADR-046-committed-locks.md) | Devkit commits its locks | Accepted |
| [ADR-047](adr/ADR-047-scripts-meet-the-gate.md) | The bundled scripts meet the gate of the source | Accepted |
| [ADR-048](adr/ADR-048-cli-check-status.md) | Separate check findings from operational failure | Accepted |
| [ADR-049](adr/ADR-049-branch-coverage-of-launcher-processes.md) | Measure launcher branches with Xdebug | Accepted |
| [ADR-050](adr/ADR-050-experimental-arfa-catalog.md) | Bind the experimental ARFA minimum to the policy version | Accepted |
| [ADR-051](adr/ADR-051-branches-counted-in-parts.md) | Count branches in parts that PHP compiles alike | Accepted |
| [ADR-052](adr/ADR-052-scanner-rules-read-the-backslash-and-the-digest.md) | Scanner rules read a leading backslash and follow a range digest | Accepted |

## Specifications

| Spec | Title | Status |
|---|---|---|
| [SPEC-001](spec/SPEC-001-project-detection.md) | Project Detection and Configuration Merging | Normative, version 1.15.0 |
| [SPEC-002](spec/SPEC-002-cli-interface.md) | CLI Command Interface and Execution Pipeline | Normative, version 1.15.0 |
| [SPEC-003](spec/SPEC-003-tool-runner.md) | Tool Runner Abstraction and Process Execution | Normative, version 1.15.0 |
| [SPEC-004](spec/SPEC-004-documentation-inventory.md) | Documentation source inventory | Normative |
| [SPEC-005](spec/SPEC-005-security-foundation.md) | Security foundation | Normative |
| [SPEC-006](spec/SPEC-006-bounded-provider-execution.md) | Bounded provider execution | Normative |
| [SPEC-007](spec/SPEC-007-provider-admission.md) | Pinned provider admission | Normative |
| [SPEC-008](spec/SPEC-008-security-configuration.md) | Declarative security configuration | Normative |
| [SPEC-009](spec/SPEC-009-security-finding.md) | Normalized security finding | Normative |
| [SPEC-010](spec/SPEC-010-security-policy-engine.md) | Security policy engine | Normative |
| [SPEC-011](spec/SPEC-011-security-evidence.md) | Canonical security evidence | Normative |
| [SPEC-012](spec/SPEC-012-ci-security-hardening.md) | CI and release security hardening | Normative |
| [SPEC-013](spec/SPEC-013-security-regression-and-disclosure.md) | Security regression and vulnerability disclosure | Draft 0.2 |
| [SPEC-014](spec/SPEC-014-security-orchestration.md) | Security foundation orchestration | Normative |
| [SPEC-015](spec/SPEC-015-performance-audit-and-evidence.md) | Performance audit, instruction gate and rule proofs | Normative |

The JSON Schemas of the exported documents are in [schema](schema/).

## Security engineering

| Document | Purpose |
|---|---|
| [Unified security scan](security/SECURITY-SCAN.md) | `kcode security:scan`: providers, owner configuration, policy and evidence |
| [Composer security provider](security/COMPOSER-PROVIDER.md) | `kcode security:sca`: the audit of a Composer lock with a pinned Composer |
| [Opt-in advanced checks](security/ADVANCED-CHECKS.md) | `kcode security:image` and `kcode security:dast` |
| [Supply-chain assurance](security/SUPPLY-CHAIN.md) | `kcode sbom`, `kcode security:dependencies` and `kcode security:release` |
| [Policy and evidence](security/SECURITY-POLICY.md) | Policy decisions, findings and evidence |
| [Security architecture](security/SECURITY-ARCHITECTURE.md) | Components and trust boundaries |
| [Threat model](security/THREAT-MODEL.md) | Assets, actors, threats and mitigations |
| [Security policy](../SECURITY.md) | Supported versions and private reporting |
| [Vulnerability response](security/VULNERABILITY-RESPONSE.md) | How a reported vulnerability is handled |
| [Roadmap](security/SECURITY-ROADMAP.md) | The security engineering items and their acceptance |
| [Regression and acceptance record](security/SECURITY-REGRESSION.md) | Regression commands and the evidence of each accepted item |
| [Foundation closure record](security/P0-CLOSURE.md) | The reduced scope of the security foundation and its acceptance |
| [Literature and standards](research/SECURITY-LITERATURE-REVIEW.md) | The sources behind the security design |
| [Provider evaluation](research/SECURITY-TOOL-BENCHMARK.md) | Candidate scanners and the decision on each |
| [PHP security research](research/PHP-SECURITY-RESEARCH.md) | The benchmark protocol and the record of the Parser-based check |

## Quality records

| Document | Purpose |
|---|---|
| [QD-V4120](quality/QD-V4120-COMPLIANCE.md) | The measured gates of release 2.0.0 against Specification 4.12.0, and the gates that stay open |
| [QD-V4111](quality/QD-V4111-COMPLIANCE.md) | The measured gates of 1.16.1 against Specification 4.11.1, and the known divergences. 1.16.1 was not published; 2.0.0 has its changes |
| [QD-V4110](quality/QD-V4110-COMPLIANCE.md) | The measured gates of release 1.15.0 against Specification 4.11.0, and the known divergences |
| [Consumer migration](quality/shared-quality-migration.md) | How a repository replaces its own copies of the shared quality tools with `kcode` |

## Standards

| Document | Purpose |
|---|---|
| [README standard](README-STANDARD.md) | The README layout and the GitHub About of every KaririCode repository |

## Repository files

| File | Purpose |
|---|---|
| [composer.json](../composer.json) | Package definition and Composer scripts |
| [Makefile](../Makefile) | Build and quality targets; `make help` lists them |
| [ci.yml](../.github/workflows/ci.yml) | Quality pipeline, full mutation campaign, Composer transport proof, performance rule proof, PHAR build smoke test, release candidate attestation and admission |
| [code-quality.yml](../.github/workflows/code-quality.yml) | Dependency validation and security audit of the project lock |
| [release.yml](../.github/workflows/release.yml) | Publishes the version in `src/Core/Devkit.php` from its signed tag once CI and Code Quality pass on `main`, if that version has no release yet, with the PHAR, its checksum, its attestation and its SBOM |
| [CHANGELOG.md](../CHANGELOG.md) | Release history and the unreleased changes |
