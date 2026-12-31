# Architecture

[Handbook](README.md) · [Configuration](CONFIGURATION.md)

```mermaid
flowchart TD
    B["bin/kcode: composition root"] --> A["Application / commands"]
    A --> D["Devkit facade"]
    D --> L["ProjectLocator + ProjectDetector"]
    L --> C["ProjectContext + DevkitConfig"]
    D --> S["ToolchainState"]
    D --> G["ConfigGenerator contract"]
    D --> R["ToolRunner contract"]
    G --> GC["Configuration implementations"]
    R --> RC["Runner implementations"]
    RC --> E["ProcessExecutor"]
    E --> H["Host"]
    E --> X["ContainerRuntime"]
    A --> Q["Shared quality / evidence"]
    A --> P["Security and documentation commands"]
```

| Layer | Responsibility |
|---|---|
| `bin/kcode` | Composition root: wires the commands, generators, runners and execution mode |
| `src/Command` | Parse options and render results |
| `src/Core` | Project discovery, configuration, provisioning and orchestration, and the documentation and assurance logic |
| `src/Documentation` | What the `docs:*` commands find in a source tree or an export, as types, and the encoders of their documents |
| `src/Contract` | Generator and runner abstractions |
| `src/Configuration` | Render the tool configs, the toolchain manifest and the Docker files |
| `src/Runner` | Resolve a tool's executable, select its config and build its arguments |
| `src/Security` | Bounded execution, pinned provider adapters, policy, findings, evidence and release admission |
| `src/Architecture` | The experimental admission of a change against a pinned architecture policy, which `kcode evidence architecture-policy-check` uses |
| `src/Mcp` | The MCP server of `kcode mcp`: the protocol, the stdio transport and the catalog of exposed tools |
| `src/Performance` | The rules, policy, findings and evidence of `perf:audit`, and the benchmarks, run modes, instruction counts and baseline of `perf:cachegrind` |
| `src/ValueObject` | Immutable settings and results |
| `src/Exception` | The exceptions `kcode` raises |
| `resources/quality` | The PHP scripts of `complexity`, `secret:scan`, `sbom`, `config:providers`, `coverage:evidence`, `perf:audit` and `perf:profile`, and the first-party PHPStan extension for cognitive complexity |
| `resources/evidence` | The Python scripts of `kcode evidence` |
| `resources/security` | The Semgrep rules of the security scan, and the record behind [ADR-041](adr/ADR-041-public-valkey-catalog-provenance.md) |
| `resources/specification` | The KaririCode Specification manifest that `kcode` checks against, and its pin |
| `resources/agents` | The Agent Skill that `kcode agent:skill` prints |

`src/Core` orchestrates through the contracts, and the entry point wires the
concrete implementations. The PHAR holds the source, the exception interfaces
of `kariricode/contract` that it implements, the only runtime dependency
([ADR-033](adr/ADR-033-official-exception-contract.md)), and an inline
autoloader, not the dependency graph of the QA tools.

A result with named fields is a `final readonly` type, not an array, and a value
of a closed set is an enum. Arrays whose values nobody has typed stay at the
edges. `Decoded`, `DocumentationJsonFields` and each `…Reader` type foreign input,
such as decoded JSON or a Composer file, `DevkitConfig` reads what a project writes
in `devkit.php`, and a `…Record` writes a published document field by field. Every
PHP type is `@internal` ([ADR-045](adr/ADR-045-php-types-are-internal.md)).

The conformance suite (`tests/Conformance`) refuses an array with named fields, an
untyped array that any other type hands out, and one that a type takes without
being listed there. Whether a set of values is closed is a question for the review.

## Provisioning lifecycle

```mermaid
sequenceDiagram
    participant U as Developer
    participant A as Application
    participant D as Devkit
    participant C as Composer
    U->>A: kcode quality
    A->>D: prepareToolchain
    D->>D: discover project and lock provisioning
    opt generated config missing or stale
        D->>D: regenerate
    end
    opt Docker mode
        D->>D: ensure container
    end
    opt toolchain missing or stale
        D->>C: install .kcode dependencies
    end
    opt project autoload missing
        D->>C: install project dependencies
    end
    D-->>A: preparation result
    A->>D: run quality pipeline
    D-->>U: report and exit
```

The project root is the nearest ancestor directory that holds a
`composer.json`; directories inside `.kcode/` are skipped. Before a tool runs,
the configuration is regenerated and the toolchain installed when either is
missing or stale. `.kcode/.provision.lock` serializes concurrent preparations,
and a change to a relevant input invalidates the generated state.

The toolchain is installed automatically only in an adopted project: one with
`devkit.php`, `devkit.lock` or `.kcode/`, or a `kariricode/*` package, unless
an explicit `auto_provision` in `devkit.php` decides otherwise. `devkit.lock`
and `auto_provision` count since 1.4.0. `KCODE_NO_PROVISION` turns automatic
installation off. See [Configuration](CONFIGURATION.md#quality-profiles),
[ADR-008](adr/ADR-008-on-demand-provisioning.md) and
[ADR-010](adr/ADR-010-consumer-independence.md).

## Resolution

```mermaid
flowchart TD
    A["Registered runner"] --> B{".kcode vendor executable?"}
    B -->|Yes| T["Toolchain binary"]
    B -->|No| C{"Project vendor executable?"}
    C -->|Yes| P["Project binary"]
    C -->|No| D{"Host mode?"}
    D -->|Yes| E["PATH lookup"]
    D -->|No| F["Unavailable"]
```

A tool runner looks for its executable in `.kcode/vendor/bin/`, then in the
project's `vendor/bin/` and, on the host only, on `PATH`, searched without a
shell and skipping its empty and relative entries (since 1.5.0). `kcode run` checks the two
vendor directories only. On the host the Composer audit runs the Composer that
`COMPOSER_BINARY` names (since 1.5.0; see
[Configuration](CONFIGURATION.md#environment-variables)), then `composer` on
`PATH`, then the vendor binary. See
[ADR-023](adr/ADR-023-path-search-without-a-shell.md). A root tool config
takes precedence only when `root_configs` is enabled and the file exists. See
[ADR-004](adr/ADR-004-binary-resolution.md) and
[ADR-009](adr/ADR-009-root-config-precedence.md).

The separate Composer graphs of the project and the toolchain avoid dependency
conflicts, but they are not a sandbox: PHPUnit may load both graphs in one
process, and the container mounts the project read-write. Keep security and
acceptance rules explicit in the consuming project's CI.

## Engineering assurance vision

Devkit brings independent engineering controls into one local-first,
evidence-driven toolchain. The diagram is the target architecture, not a claim
that every pillar is implemented: the table below it lists what each pillar
holds.

```mermaid
flowchart TB
    subgraph Pillars["Engineering Assurance · Target architecture"]
        direction TB
        Q["Quality<br/>Engineering"]
        S["Security<br/>Engineering"]
        C["Supply Chain<br/>Assurance"]
        A["Architecture<br/>Assurance"]
        K["Knowledge<br/>Engineering"]
        P["Performance<br/>Engineering"]
        G["Compliance<br/>Engineering"]
    end
    Q --- D["KaririCode Devkit<br/>Evidence-Driven Software Engineering"]
    S --- D
    C --- D
    A --- D
    K --- D
    P --- D
    G --- D
    D --> E["Unified policy, evidence and traceability"]
    E --> R["Local · Docker (optional) · CI/CD"]
    classDef core fill:#274b40,stroke:#379577,color:#fff,stroke-width:2px
    class D core
```

| Pillar | Commands |
|---|---|
| Quality | `quality`, `cs:fix`, `analyse`, `test`, `rector`, `complexity`; mutation testing with `run infection` and `evidence` |
| Security | `security`, `secret:scan`, `security:sca`, `security:scan`, `security:image`, `security:dast` |
| Supply chain | `sbom`, `security:dependencies`, `security:release`; the checksum and attestation of each release |
| Architecture | `docs:architecture` |
| Knowledge | The other `docs:*` commands |
| Performance | `perf:audit`, `perf:cachegrind`, `perf:profile` (optional Excimer) |
| Compliance | `spec:check`: the KaririCode Specification |

`kcode assure` is the unified decision of the diagram: it runs
the controls a profile selects, each of them one of the commands above, and can
export a versioned summary with their reports.

[Security architecture](security/SECURITY-ARCHITECTURE.md) ·
[Threat model](security/THREAT-MODEL.md) ·
[Roadmap](security/SECURITY-ROADMAP.md) ·
[Research and standards](research/SECURITY-LITERATURE-REVIEW.md)
