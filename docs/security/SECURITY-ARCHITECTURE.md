# Security architecture

[Handbook](../README.md) · [Threat model](THREAT-MODEL.md) · [Policy and evidence](SECURITY-POLICY.md)

The security commands described here are unreleased: they exist only on the
`main` branch. Release 1.3.1 has `kcode security` (Composer audit),
`kcode secret:scan` and `kcode sbom`.

```mermaid
flowchart TD
    CLI["security:sca / scan / image / dast"] --> O["SecurityOrchestrator"]
    O --> A["Pinned provider admission"]
    A --> B["Bounded execution"]
    B --> P["Provider adapters"]
    P --> N["Normalized findings + execution outcomes"]
    N --> G["Policy evaluation"]
    N --> E["Canonical evidence"]
    G --> E
    E --> X["Summary / evidence JSON / SARIF"]
    E --> R["security:dependencies / security:release"]
```

The core stays zero-dependency PHP, and the existing `ToolRunner` and
`ProcessExecutor` boundaries are unchanged. External tools are optional and
pinned; there is no mandatory SaaS, Docker, Kubernetes, portal or Parser
dependency. Tool execution, findings, policy decisions and evidence are kept
apart. Provider metadata is preserved and an unsupported feature is reported,
not hidden. The project owns its policy and Devkit owns the reusable
mechanisms; a diagnostic is never presented as a certification.

## Trust boundary

`kcode` runs on a trusted host and, by default, loads the project's Composer
autoloader and `devkit.php`. The
[startup trust mode](../CLI.md#startup-trust-mode-unreleased) refuses that
before the autoloader loads and admits only `security:doctor`, which runs no
check: an untrusted checkout cannot be scanned. The security commands read the
owner's documents (configuration, policy, authorization) from paths given on
the command line and admit each of them by its SHA-256; they never take them
from the checkout's PHP. See
[ADR-012](../adr/ADR-012-startup-trust-boundary.md).

## Components

| Component | Role |
|---|---|
| `BoundedExecutor` | Runs a provider as a direct child process on a Linux host, with a controlled environment, a deadline, cancellation and bounded captured output. It does not limit the total resources of the process tree and is not a sandbox ([ADR-013](../adr/ADR-013-bounded-provider-execution.md)). |
| `PinnedProviderExecutor` | Admits an executable by path and SHA-256 before `BoundedExecutor` runs it: an integrity check of a protected installation, not publisher authentication, and the check and the execution are not atomic ([ADR-014](../adr/ADR-014-pinned-provider-admission.md)). |
| `SecurityConfiguration` | Parses the owner configuration into provider declarations; it never loads checkout PHP, discovers files or runs tools ([ADR-015](../adr/ADR-015-declarative-security-configuration.md)). |
| `SecurityFinding`, `FindingSet` | Normalized findings, with the provider's metadata and classification apart from operational results and policy decisions; only identical canonical records are merged ([ADR-016](../adr/ADR-016-normalized-security-findings.md)). |
| `TrustedPolicyLoader`, `SecurityPolicyEngine` | Load the owner policy admitted by digest and decide: completeness, declared pins and scopes, and the severity threshold ([ADR-017](../adr/ADR-017-fail-closed-security-policy.md)). |
| `SecurityEvidence` | Canonical evidence that binds the reports and the recomputed decision to the declared source and run context and to the owner documents; independent verification requires the expected digest and context ([ADR-018](../adr/ADR-018-security-evidence-integrity.md)). |
| `SecurityReport` | The readable summary and the SARIF 2.1.0 report. |
| Provider adapters | Composer audit, Psalm taint analysis, Gitleaks, Semgrep, Trivy and ZAP. |
| `DependencyInventory`, `DependencyReview` | The SBOM reading and the review by scope of `security:dependencies`. |
| `ReleaseAdmission`, `ReleaseProvenance` | The decision of `security:release`, with the artifact attestation verified by a pinned GitHub CLI. |

## Foundation boundary

The maintained path is trusted startup refusal, explicit owner configuration,
pinned bounded execution with cancellation, normalized findings, a fail-closed
policy and canonical evidence; the
[foundation closure record](P0-CLOSURE.md) holds its scope. Callers supply the
source context and its digests, and Devkit does not measure the source tree.
Where isolation or provenance is needed, Devkit relies on established external
mechanisms, such as GitHub artifact attestations for release admission. It
includes no custom cryptographic trust infrastructure, cgroup backend or Git
reconstruction engine.

The security commands are added beside `kcode security` and
`kcode secret:scan`, which keep their behavior. `kcode sbom` also records
scopes, the dependency graph and unresolved requirements on `main`: see
[supply-chain assurance](SUPPLY-CHAIN.md). See
[ADR-011](../adr/ADR-011-security-architecture.md) and
[SPEC-005](../spec/SPEC-005-security-foundation.md).
