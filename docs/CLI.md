# CLI reference

[Handbook](README.md)

```text
kcode [--docker|--no-docker] command [options] [arguments]
```

Global flags before a literal -- override KCODE_DOCKER, then docker.enabled. --help and --version work without project context.

| Command | Behavior / options |
|---|---|
| init | Provision; --config, --lock, --skip-install |
| migrate | Preview --dry-run / --check; --keep-configs; -n / --no-interaction |
| test | PHPUnit; --suite=Unit, --coverage, --filter |
| analyse | PHPStan and Psalm |
| cs:fix | Apply fixes; --check is read-only |
| rector | Preview; --fix applies |
| format | Apply style and Rector |
| security | Composer audit |
| security:doctor (unreleased) | Pre-autoload trust-mode diagnostic; no scans or project execution |
| quality | Style check, PHPStan, Psalm, PHPUnit |
| run | Execute installed binary by name, forwarding arguments |
| up | Start container; --build rebuilds |
| down | Stop/remove containers; --volumes can remove data |
| shell | Interactive shell |
| exec | Execute container command |
| ps | Container status |
| logs | Container logs; --follow |
| clean | Remove .kcode/build; --all purges .kcode |
| complexity (1.3.0+) | Method budgets; source directory and optional baseline |
| secret:scan (1.3.0+) | Credential patterns; --self-test |
| sbom (1.3.0+) | CycloneDX 1.5 from Composer locks |
| coverage:evidence (1.3.0+) | Trusted coverage PHP export |
| evidence (1.3.0+) | Host Python diagnostics |
| docs:discover (unreleased) | Read-only documentation source inventory (JSON) |
| docs:lint (unreleased) | Bounded Markdown and relative link checks (JSON) |
| docs:provenance (unreleased) | Verify inventory bytes against Git HEAD (JSON) |
| docs:extract (unreleased) | Named PHP types and directly declared methods (JSON) |
| docs:examples (unreleased) | PHP example inventory and parse status (JSON); no execution |
| docs:verify (unreleased) | Minimum documentation structure gate (JSON); see [Documentation](DOCUMENTATION.md) |

```bash
kcode test --suite=Unit
kcode test --filter=testExample
kcode run phpstan analyse --no-progress
kcode run psalm --show-info=false
kcode cs:fix --check
kcode rector
kcode security
```

Generic run requires a binary name, not a path; searches .kcode/vendor/bin then vendor/bin; returns 127 if missing. Add optional tools through devkit.php tools. Archive reports before cleaning. Review migration and formatting changes before committing.

```mermaid
flowchart LR
    A["Prepare"] --> B["Style check"] --> C["PHPStan"] --> D["Psalm"] --> E["PHPUnit"] --> F["QualityReport"]
```

A standard pipeline pass is not mutation or release certification. See [Evidence](EVIDENCE.md) and [Docker](DOCKER.md).

### Explicit startup trust mode (unreleased)

Use an independently verified launcher and trusted PHP runtime. The following
invocations do not load the target project's Composer autoloader or devkit.php:

```bash
kcode --untrusted security:doctor
KCODE_UNTRUSTED=1 kcode security:doctor
```

In untrusted mode every other command, including help, version, Docker and
read-only-looking commands, is refused with exit 2. The exact doctor command
reports mode, not scan results. No project is inspected. The flag is recognized
before a literal --. Environment values are 0, 1 or empty/unset; invalid values
are refused. Either opt-in is sufficient. Default execution remains legacy
trusted mode; no automatic trust inference. KCODE_NO_PROVISION is not a trust
boundary. Do not execute a launcher supplied by an untrusted checkout.

### Documentation quality gates (opt-in)

- `kcode docs:coverage [--min=0..100]`: direct API candidate PHPDoc presence, JSON.
- `kcode docs:examples:verify [--require-complete]`: tokenizer syntax gate, JSON, no example execution.

Both run on the host and do not modify the existing quality pipeline.

- `kcode docs:references`: bounded local Markdown anchor check.
- `kcode docs:quality [--min=0..100] [--require-complete] [--provenance]`: aggregate documentation gates.

- `kcode docs:architecture`: declaration dependency graph, coupling and strongly connected components (JSON, host).

`kcode docs:architecture [--forbid=SourceNamespace:TargetNamespace]` also reports namespace metrics and checks optional forbidden internal dependency prefixes.

- `kcode docs:traceability [--require-manifest]`: verify explicit source/symbol links against the inventory; JSON, host, opt-in.

- `kcode docs:export [--provenance]`: versioned knowledge JSON with section digests and optional scoped Git provenance. Redirect output outside inventoried paths.

- `kcode docs:export --release=TAG`: verify local release tag and export with provenance.
- `kcode docs:export:verify [--publication] FILE`: independent artifact admission checks.
- `kcode docs:federate [--publication] FILE...`: build a cross-component index from admitted artifacts.

- `kcode docs:traceability:coverage [--strict]`: explicit specification/contract link coverage.
- `kcode docs:evidence:verify [--strict]`: pinned evidence digest verification.

- `kcode docs:portal [--preview] FILE...`: deterministic version-scoped portal route and search catalog from admitted knowledge artifacts. Default requires release admission.

- `kcode docs:portal:content [--preview] FILE`: verify the local source inventory and hydrate portal page payloads; JSON, host.

## P1.1 — Pinned Composer audit (unreleased)

`kcode --no-docker security:sca <composer-path> <version> <sha256> <composer-home> <revision> <source-sha256> <clean|dirty>` runs Composer audit on the project's lock file via the trusted-host security orchestrator. Supply the canonical path to an independently approved executable, its version and independently trusted SHA-256, a dedicated protected Composer home without global config/auth/manifest, and independently measured revision/source context. The source identity is caller supplied, not measured by DevKit. The caller is responsible for trusted project/repository configuration and runtime; network advisory access is needed. Custom Composer audit/policy configuration, Docker and credentialed private repositories are not supported by this initial command. A Composer warning on stderr or unsupported/suppressed policy report fails closed; no raw diagnostics exported. Output is canonical evidence JSON. Exit 0 clean, 1 blocking findings (including abandoned packages), 2 incomplete/invalid. Legacy `kcode security` is unchanged. See the [P1.1 contract](security/COMPOSER-PROVIDER.md).
