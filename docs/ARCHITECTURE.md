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
```

| Layer | Responsibility |
|---|---|
| bin/kcode | Wire commands, generators, runners and execution mode |
| Command | Parse options and render results |
| Core | Project discovery, configuration, provisioning and orchestration |
| Contract | Generator and runner abstractions |
| Configuration | Render tool configs, tool manifest and Docker files |
| Runner | Resolve executable, select config and construct arguments |
| ValueObject | Immutable settings and results |
| resources | Unreleased bundled quality scripts and Python diagnostics |

Core orchestrates contracts. The entry point wires concrete implementations. The PHAR contains source and an inline autoloader, not the QA dependency graph.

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

Nearest ancestor composer.json establishes the root. Any project with devkit.php, devkit.lock or an existing .kcode is eligible for automatic provisioning; explicit auto_provision overrides eligibility and the environment opt-out wins. Legacy KaririCode package behavior remains only for compatibility. Quality profiles are selected independently of adoption. See ADR-010. A provision lock serializes preparation; relevant input changes invalidate generated state.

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

Generic kcode run checks only the two vendor directories; Composer audit has special Composer resolution. Root configs win only when enabled and present. See [ADR-004](adr/ADR-004-binary-resolution.md), [ADR-008](adr/ADR-008-on-demand-provisioning.md), [ADR-009](adr/ADR-009-root-config-precedence.md).

Separate Composer graphs reduce dependency duplication but are not a sandbox. PHPUnit may load both graphs in one process. Docker mounts the project read/write. Keep security and acceptance rules explicit in consumer CI.
