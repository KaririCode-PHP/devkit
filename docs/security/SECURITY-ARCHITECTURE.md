# Security architecture

Status: proposed architecture; only the existing controls and explicitly listed foundation changes are implemented.

```mermaid
flowchart TD
    CLI["CLI / existing commands"] --> O["Assurance orchestrator"]
    O --> T["Trust context and execution plan"]
    T --> P["Provider adapters"]
    P --> N["Normalized findings + execution outcomes"]
    N --> G["Policy evaluation"]
    N --> E["Evidence and provenance"]
    G --> E
    E --> X["JSON / SARIF / CycloneDX / knowledge projection"]
```

Keep the zero-dependency PHP core and existing ToolRunner / ProcessExecutor boundaries. External tools are optional, version-pinned adapters; no mandatory SaaS, Docker, Kubernetes, portal or parser dependency. Separate tool execution from findings, policy decisions and evidence. Preserve original provider metadata and report unsupported features. Consumer owns policy; DevKit owns reusable mechanisms. Never elevate a diagnostic into a certification.

Trust context must be established before config execution or provisioning. Untrusted mode may inspect declarative data only; active tools requiring project execution must be refused or explicitly isolated. The explicit startup refusal mode is an initial implementation candidate: it runs before autoload and admits only an informational doctor. Legacy execution remains trusted; declarative inspection and isolated active scans are not yet implemented. See [ADR-012](../adr/ADR-012-startup-trust-boundary.md). Generic adoption under ADR-010 is preserved.

Public compatibility: legacy kcode security remains Composer audit, secret:scan and sbom remain available. Proposed namespaced commands are staged; no silent expansion of legacy behavior. See [ADR-011](../adr/ADR-011-security-architecture.md) and [SPEC-005](../spec/SPEC-005-security-foundation.md).

## Bounded execution candidate

A separate Linux-host Security/BoundedExecutor primitive is introduced for future providers, preserving the existing ProcessExecutor. It controls child environment, deadline and captured output, not total process resources or trust. No existing CLI command is routed to it yet. See [ADR-013](../adr/ADR-013-bounded-provider-execution.md).

## Pinned provider admission candidate

Future adapters can use PinnedProviderExecutor to require explicit SHA-256 admission before BoundedExecutor. No legacy runner is migrated. This is a protected-installation integrity check, not publisher authentication or atomic verification/execution. See [ADR-014](../adr/ADR-014-pinned-provider-admission.md).

## Declarative configuration candidate

SecurityConfiguration parses caller-supplied JSON bytes into immutable provider declarations and required references. It never loads checkout PHP, discovers files or executes tools. TrustedPolicyLoader and SecurityPolicyEngine are available through the trusted-host orchestration API. See [ADR-015](../adr/ADR-015-declarative-security-configuration.md).

## Normalized finding candidate

SecurityFinding separates provider metadata and classification from operational results and policy decisions; FindingSet removes identical canonical records only. No cross-provider correlation or proof of provenance. See [ADR-016](../adr/ADR-016-normalized-security-findings.md).

## Policy evaluation candidate

SecurityPolicyEngine consumes trusted adapter reports and owner configuration, evaluates completeness, declared pin and scope consistency and a severity threshold. Sorted reasons are distinct from execution outcomes. No CLI integration or evidence authentication is claimed. See [ADR-017](../adr/ADR-017-fail-closed-security-policy.md).

## Evidence integrity candidate

SecurityEvidence binds normalized reports and recomputed policy decisions to declared source/run context and owner policy/configuration. Its independent verification entrypoint requires expected digest and context. Authenticity and independent source measurement are outside the essential P0; callers supply trusted context and digests. See [ADR-018](../adr/ADR-018-security-evidence-integrity.md).

## Essential foundation boundary

The maintained path is trusted startup refusal, explicit owner configuration, pinned bounded execution with cancellation, normalized findings, fail-closed policy and canonical evidence. See [P0 closure](P0-CLOSURE.md). Keep the direct execution contract. The P1 scanner adapters (Composer, Psalm taint analysis, Gitleaks, Semgrep) run on this path as it is. P1 adds report parsing, report rendering and one method that reads the provider reports back from an evidence document; see the [unified security scan](SECURITY-SCAN.md). Rely on established external isolation and upstream supply-chain verification when justified. No custom crypto trust infrastructure, cgroup backend or Git reconstruction engine is included.
