# Documentation sources and verification

[Handbook](README.md) · [README standard](README-STANDARD.md) · [CLI](CLI.md)

The `docs:*` commands exist since 1.4.0, and `docs:examples:run` since 1.6.0.
Devkit owns the reusable verification mechanisms; a portal owns rendering,
aggregation, release resolution and localization. Each component repository
remains the canonical source of its technical content.

## Commands

Run them in a trusted Composer project or one of its subdirectories:

```bash
kcode docs:discover > documentation-inventory.json
kcode docs:verify > documentation-verification.json
```

The inventory commands run on the host without toolchain provisioning, regardless of
the Docker setting. The output is JSON with `schemaVersion` 1.0, the package
name and PHP constraint, sorted repository-relative paths, roles, SHA-256
hashes and issues. The inventory includes the root documentation and selected
text and source files under `docs`, `src`, `tests` and `examples`. `ADR`/`adr`
and `SPEC`/`spec` are classified case-insensitively. Symlinks in the scanned
scope are rejected.

Discovery succeeds even when the report lists missing required documents.
Verification returns exit 1 for a missing `README.md`, `LICENSE` or
`composer.json`, an invalid package name or a missing PHP constraint. Malformed metadata, read
errors and invalid arguments also fail. This is a minimum structure gate,
not a general Markdown linter or correctness proof.

## Knowledge pipeline

The `docs:*` commands export verified, versioned knowledge
artifacts for any valid Composer package. The project owner selects the
sources, the disclosures, the release tags and the publication criteria; a
downstream consumer owns acquisition, rendering, branding, hosting and
deployment.

```mermaid
flowchart LR
    S["Project source and Markdown"] --> I["Inventory and provenance"]
    I --> E["Declarations and architecture"]
    E --> T["Traceability and evidence identities"]
    T --> X["docs:export"]
    X --> V["docs:export:verify"]
    V --> F["docs:federate"]
    V --> P["docs:portal / content"]
    F --> P
    P --> A["Admitted page bundles"]
    A --> K["KaririCode Engineering Portal"]
    A --> U["Independent portals and CI consumers"]
    K --> Q["Consumer publication policy"]
    U --> R["Consumer publication policy"]
```

The KaririCode Engineering Portal is one downstream consumer, not an input to
Devkit: the discovery of KaririCode repositories, the public inventory and the
brand assets belong to the portal's own repository. A documentation export
does not execute examples, certify runtime behavior or authorize public
disclosure.

## Provenance and boundaries

Hashes identify the bytes read from the working tree, not a Git commit. A
consumer must acquire a pinned checkout and independently record its commit
and release mapping. Do not hash a concurrently edited checkout. No PHP
source, examples or test files are executed by these inventory operations.
The usual `kcode` project discovery still assumes a trusted project configuration.
No generated files are written by the commands themselves.

## Independent editorial and provenance gates

```bash
kcode docs:lint
kcode docs:provenance
```

The lint gate checks closed backtick and tilde fences, a single ATX H1 in
root READMEs, and simple relative inline link destinations. It skips
fenced examples, lines containing inline code or backslashes, absolute
URLs, query strings, images, and complex Markdown destinations. It does
not validate fragments, reference-style links, HTML or rendering.

The provenance gate requires Git on the host and a Composer project at
the repository root. It resolves HEAD once, reads its Git tree and checks
each inventoried file's raw bytes against its Git blob ID (SHA-1 or
SHA-256). Missing tracked sources and untracked or modified inventoried
sources fail, even if Git ignores them. Checkout filters and line-ending
conversions that alter bytes also fail by design. The gate does not attest
other files, resolve release tags, certify source authenticity, or replace
a pinned immutable checkout. Both commands emit JSON and fail on issues.

## Source and example extraction

```bash
kcode docs:extract
kcode docs:examples
```

Extraction uses PHP's native tokenizer with `TOKEN_PARSE`. The type inventory
lists named classes, interfaces, traits and enums declared in inventoried
`src` files, with namespace, location and file SHA-256. This is not a public
API classification: internal and conditional declarations may appear.
The extraction report is `schemaVersion` 1.11. Each type includes declared modifiers,
raw attribute groups, PHPDoc, an explicit @internal marker and directly declared
methods. Each method includes visibility (default public), modifiers, attributes,
PHPDoc, source line, raw signature from the function keyword, parameter-list text,
return-type text and return-by-reference status. Nested closures and methods of
anonymous classes are not attributed to the containing type.

Parameter details include zero-based position, name, source line, raw declared
type, by-reference and variadic flags, presence of a default, unevaluated default
expression, attribute groups and promotion modifiers (including asymmetric setter
visibility). The original parameter-list text is retained. Defaults are never
executed or resolved; explicit null differs from absence of a default.

The members array lists directly declared properties, class constants and enum
cases, including shared types in multi-member declarations, raw modifiers,
attribute groups, PHPDoc, explicit internal markers, and unevaluated initializer
or backing-value expressions. Property hook bodies are preserved as raw source. Hook details identify get/set,
raw headers, expression/block/abstract form, final and reference markers.
The body is opaque; effective backing storage and hook compatibility are not inferred. Promoted properties remain
represented by constructor parameters.

The relationships object contains declared extends and implements name lists,
trait use groups with source lines and raw adaptation blocks, and the enum
backing type. Names retain their lexical spelling (including aliases, qualified
and namespace-relative forms). Namespace imports, closure captures and trait
uses inside nested anonymous classes are not emitted as direct relationships.
The separate resolvedRelationships object qualifies direct extends, implements
and trait-use names using the declaration's namespace and class-like imports,
including aliases, grouped imports and namespace-relative names. Function and
constant imports are excluded. Trait-use groups retain their order. These names
are lexical resolution results, not proof that targets exist or are compatible.
Raw adaptations are retained; method selection supports the bounded subset described below. Consumers must not treat raw names as resolved graph identities.

The typeResolutions object contains arrays aligned by index with methods and
members, including each method's return type and parameter list. Each declared
native type contains a normalized expression, ordered atoms with raw spelling,
kind and target, and a complete flag. Missing declarations are null. Builtin
types remain builtin; class-like names use the namespace resolver. The
nullable, union, intersection and DNF operators are retained. Self and parent
are bound only where their declaring context provides a concrete lexical
target. Static and trait-dependent self/parent remain contextual with null
targets. Complete indicates that all encountered atoms have targets, not
type validity, existence, compatibility or runtime behavior. PHPDoc generic
types, aliases inside PHPDoc and inherited types are not resolved.

The hierarchies array is aligned with the symbols array. It records reachable
classes, interfaces and traits in deterministic depth-first discovery order
over the inventoried resolved relationships. PHP class-like name matching
is case-insensitive; repeated paths are deduplicated, roots excluded from
their own closure. Missing targets are reported as outside-inventory, not
as invalid PHP. Duplicate declarations are ambiguous; incompatible target
kinds and cyclic back edges are reported explicitly. Traversal stops at
unresolved or invalid edges. Complete means no such issues were encountered,
not that PHP inheritance rules have been certified. Trait reachability
does not establish effective method composition or adaptation semantics.
No external packages are loaded by hierarchy traversal.

The methodCompositions array is aligned with symbols. It selects method
declarations for known parent chains, interface extension and supported
trait groups, using case-insensitive method identity, declared-over-trait-
over-parent precedence and exclusion of private inherited methods.
Each selected declaration retains its source owner, path, hash, line,
visibility, abstract flag, original declaredName and origin relative to the requested type.
Interface implementations are not synthesized from interface requirements.

Trait selection supports one qualified insteadof directive per method in a
use group (including multiple excluded traits), qualified aliases and
unqualified aliases with a unique original provider, and visibility-only
changes on retained methods. Aliases may reference explicitly excluded
methods. Trait names are resolved in the declaring namespace/import context,
which is also emitted as namespaceContext. Unresolved targets, competing
precedence rules, ambiguous aliases, unsupported adaptations and alias collisions
are conservative diagnostics rather than guessed selections.

Composition is deliberately conservative: unresolved or ambiguous parents
or traits, cycles, incompatible target kinds, unsupported trait adaptations,
different trait declarations of the same method, ambiguous multiple
interface declarations and abstract-trait/parent interactions report issues.
An incomplete composition emits only directly declared methods (or none
for an ambiguous root), not speculative inherited methods. Complete means
the supported selection procedure had no reported issues, not PHP runtime
validity, signature compatibility, visibility/final override certification
or a complete API. Properties, constants, promoted properties and hooks
are not composed by method selection; abstract requirements remain limited.
Final method modifiers and supported final trait adaptations are retained;
known overrides of final inherited methods, reduced visibility and changed static
modifiers produce diagnostics (non-abstract parent constructors are exempt from
the visibility/static checks). This is not signature compatibility analysis.

The memberCompositions array selects direct properties and constants and
non-private members of known parent classes, with case-sensitive member
identity and source provenance. It falls back to direct members when
traits, implemented/extended interfaces, ambiguous or external parents
or cycles prevent reliable selection. It excludes synthesized promoted
properties and does not check property/constant compatibility.

The apiSurfaces array classifies directly declared types and members as
explicit-api (an explicit @api marker), candidate (public but unmarked),
internal or non-public. Type-level @internal excludes its members.
Counts measure PHPDoc presence among explicit-api and candidate items,
not documentation quality, completeness of the inherited API, or
a release support guarantee. There is no mandatory threshold.

The phpDocTags object inventories line-leading PHPDoc tags for types, methods
and members, aligned to declaration order. Generic expressions and descriptions
are retained as text; multiline continuations, type alias resolution and
semantic PHPDoc interpretation are not performed.

This is a lexical declaration index, not a complete API contract: inherited and
trait-imported members, runtime types and contractual support status are not inferred. Public
visibility alone does not establish an officially supported API.

Example inventory lists closed top-level PHP-labelled Markdown fences and
PHP files under `docs` and `examples`. Entries carry source path, inclusive
line span and SHA-256 of the extracted bytes (fenced bodies joined by LF
without a trailing delimiter). The syntax status is parsed, invalid or
fragment (no opening PHP tag). Token parsing does not establish full
compilation or runtime success. The inventory reports invalid examples
without failing the command. It does not execute or include source files.

## Opt-in documentation quality gates

```bash
kcode docs:coverage
kcode docs:coverage --min=80
kcode docs:examples:verify
kcode docs:examples:verify --require-complete
```

Coverage reports the aggregate direct API candidate PHPDoc-presence ratio,
counts and missing declarations. Without a threshold it is diagnostic.
A positive integer threshold fails on an empty candidate set or if the
exact ratio is below the requested percentage; display rounding is not used
for comparison. An empty candidate set has a null percentage.

Example verification fails on invalid native tokenizer syntax. Fragments
are informational unless `--require-complete` is given. Examples are never
executed, and parsed does not mean fully compiled or runtime-correct.
Both gates run on the host, emit deterministic JSON and remain opt-in.

## Running the examples

```bash
kcode docs:examples:run
kcode docs:examples:run --timeout=60 --json
```

Since 4.5.0, the KaririCode Specification (§17.3) asks that the examples of the documentation run. This command runs
the `php` fences of `README.md`, of `README.pt-br.md` and of the Markdown under `docs/`, decision records
excepted, and the `php` fences inside the docblocks of `src/`. Each runs in a fresh PHP process, after
`vendor/autoload.php` and, when the project has it, `tests/Documentation/prelude.php`, the place for the
fixtures several examples share. Assertions are on (`zend.assertions=1`, `assert.exception=1`), and a
notice, a warning or a deprecation is an error. An example passes when it exits 0, so an `assert()` in an
example is a test.

An example without `<?php` gets `<?php` and, unless it declares them, strict types. One that opens with
`// illustrative` is a sketch: it is not run and is reported as skipped; a reason may follow the marker.
Each example has 30 seconds, or what `--timeout` gives (1 to 300); one that runs longer is stopped and
fails. A failure names the source and the line of the example (`README.md:42`), not the file the command
wrote.

The result is passed (exit 0), failed (exit 1) or incomplete (exit 2: no `vendor/autoload.php`, no
writable directory, a PHP that cannot start and, since 1.16.1, a container that `kcode` cannot start or
a `composer.json` or `devkit.php` that it cannot use). Unlike the other commands of this page, it runs the
project's code, as `kcode test` does, in the project container in Docker mode; run it on a checkout you
trust. It is not part of `docs:quality` ([ADR-025](adr/ADR-025-documentation-examples-run.md)).

## Unified policy and references

```bash
kcode docs:references
kcode docs:quality --min=80 --require-complete
kcode docs:quality --provenance
```

Reference checking supports simple inline local fragments against inventoried
Markdown documents with plain ASCII ATX headings, including duplicate heading
suffixes. Complex heading markup, HTML, Setext-like lines, non-ASCII fragments
and unavailable destinations are skipped, not certified. Existing lint checks
local file existence. This is not a full Markdown parser or renderer.

The opt-in quality command aggregates structure, lint, references, coverage
and example syntax gates, and optionally Git provenance. Reports contain
per-check details and a failed-check list. Operational errors abort; no
existing mandatory pipeline is modified. A pass is bounded to the checks.

## Declaration architecture graph

```bash
kcode docs:architecture
```

The report inventories unique named declarations and evidence-bearing edges
for extends, implements, trait use, native parameter/return and member types.
Concrete contextual targets are included except self-type references. Builtins
and unresolved contextual atoms are excluded. Edges identify source path,
line, optional member and internal/outside-inventory/ambiguous target status.
Duplicate case-insensitive declarations are listed separately and excluded
as graph sources. Outside-inventory targets are not necessarily missing PHP
classes.

Node coupling counts distinct internal incoming/outgoing neighbors, distinct
external targets and ambiguous targets. Cycles are strongly connected
components of the internal declaration graph (including explicit self-loops),
not necessarily invalid inheritance or runtime dependency cycles. The graph
does not analyze method bodies, dynamic calls, PHPDoc types or package-level
dependencies. The command is diagnostic, read-only and deterministic.

## Namespace metrics and opt-in boundaries

```bash
kcode docs:architecture
kcode docs:architecture '--forbid=App\Domain:App\Infrastructure'
```

Schema 1.1 aggregates internal declaration edges by exact namespace (case
insensitive). Distinct neighboring namespaces define incoming/outgoing
counts; reference occurrences are counted separately. Namespace instability
is outgoing/(incoming+outgoing), null when isolated. Abstractness is the
ratio of interfaces and abstract classes to all classes and interfaces;
traits and enums are excluded, and an empty denominator yields null.
These are scoped namespace metrics, not package-level Martin metrics.
Namespace cycles exclude intra-namespace edges. Namespace reports also include
the distance `|A + I - 1|`, computed before rounding and null when either
metric is undefined.

Repeat `--forbid` to reject internal references from a namespace prefix to
another prefix, including nested namespaces and excluding similarly named
siblings. Violations retain the original edge evidence. Without rules the
command is diagnostic; with rules, violations return exit 1. External and
ambiguous targets are not certified by this policy.

## Explicit engineering traceability

```bash
kcode docs:traceability
kcode docs:traceability --require-manifest
```

The optional `docs/traceability.json` manifest declares directional links.
Each link has a relation (implements, specifies, decides, verifies, documents
or supports), plus from and to endpoints containing kind (file or symbol)
and id (an exact inventoried repository-relative path or a named PHP type).
Symbol identity is case-insensitive. Example:

```json
{
  "schemaVersion": "1.0",
  "links": [
    {
      "relation": "implements",
      "from": {"kind": "symbol", "id": "App\\Service"},
      "to": {"kind": "file", "id": "docs/spec/SPEC-001.md"}
    }
  ]
}
```

The report includes specification, decision, evidence and test files,
interface declarations, and resolved links with source path, hash, role
and declaration line when applicable. Missing, ambiguous, identical or
duplicate endpoints/links and invalid relation names are diagnosed.
A missing manifest is informational unless `--require-manifest` is given.
The manifest is hashed; relations are explicit author assertions, not
proof of implementation, test success or contractual compliance. No
evidence payload is executed or certified. No mandatory gate is changed.

## Canonical knowledge export

```bash
kcode docs:export > knowledge.json
kcode docs:export --provenance > knowledge.json
```

Export schema 1.0 packages the inventory, declarations, architecture,
traceability, example verification, lint and reference reports. Each
section retains its own schemaVersion. The manifest lists section names,
schema versions and SHA-256 digests of compact PHP JSON serialization
(`JSON_UNESCAPED_SLASHES`, `JSON_THROW_ON_ERROR`), preserving key order.
The envelope carries package metadata, inventory digest, combined
sections digest, source count, optional Git revision and gate issues.
Digests identify serialized content, not a signature or external trust.

Without provenance the revision is null. With provenance, the scoped
Git comparison is included and failures produce exit 1. Export also
fails on inventory, traceability, example syntax, lint or reference
issues, while preserving diagnostic JSON. Operational errors abort.
A before/after inventory comparison rejects observed source changes;
use an immutable checkout, since it is not an atomic filesystem snapshot.
Write output outside inventoried paths to avoid self-reference.
The export contains source metadata and PHP declarations; review before
publishing proprietary material. It does not certify a release tag,
evidence validity, full PHP semantics or documentation correctness.

## Knowledge integrity, release identity and federation

```bash
kcode docs:export --release=v1.2.3 > knowledge.json
kcode docs:export:verify knowledge.json
kcode docs:export:verify --publication knowledge.json
kcode docs:federate --publication first.json second.json
```

Release export enables Git provenance and checks the exact local tag ref
against the inspected commit (lightweight or annotated tags are accepted).
Only the documented version-tag profile is accepted. It is not remote
release verification, tag signing or publisher authentication.

The [knowledge export envelope schema](schema/knowledge-export-1.0.schema.json)
provides a JSON Schema 2020-12 profile for external consumers. It does not
express digest recomputation, cross-section identity or all nested semantics;
use the independent inspector for those implemented consistency checks.

Independent inspection verifies the envelope profile, supported section
versions, ordered manifest and digests, inventory/source identities,
declaration and architectural reference rows, gate status, and declared
revision/release consistency. It does not validate every nested semantic
field. A document that is not JSON, or that holds a number beyond the range
of a float (since 1.5.0), is refused with the issue `Invalid JSON.`.
Publication admission additionally requires passing recorded gates,
provenance and a matching recorded release identity. The portal must acquire
artifacts from trusted producers and independently enforce its authorization
and disclosure policies. Self-recomputed hashes do not prove authenticity.

Federation accepts explicit local JSON artifacts, one admitted version per
package. It builds a case-insensitive symbol ownership index and resolves
outside-inventory architectural edges against unique declarations across
components. Ambiguous and unresolved references remain explicit; no
namespace-prefix guessing. These diagnostics are not automatic gate
failures. Federation schema 1.1 adds `componentGraph`, with distinct
neighbors, reference counts and strongly connected components over the
uniquely resolved cross-component declaration references; these are not
Composer package dependency constraints. Federation does not retrieve
repositories or publish content.

## Traceability coverage and evidence digests

```bash
kcode docs:traceability:coverage --strict
kcode docs:evidence:verify --strict
```

Traceability coverage counts specification files and interface declarations
with explicit incoming implements links from a class or implementation file,
and verifies links from test files. Strict mode requires both for each target
and a nonempty scope. These links do not establish test execution or semantics.

The evidence manifest `docs/evidence-manifest.json` has `schemaVersion` 1.0
and `artifacts` entries containing `path` and `sha256`. Only inventoried
evidence files under `docs/quality` qualify. Strict mode requires a manifest and at least one
checked artifact. Digest mismatches, duplicate or out-of-scope entries fail.
The manifest pins bytes, not validity, authenticity or successful test runs.

Both strict checks are opt-in, each on its own, and publication admission
does not require them.

## Portal catalog integration

```bash
kcode docs:portal component-a.json component-b.json > catalog.json
kcode docs:portal --preview knowledge.json > catalog.json
```

The versioned catalog is a presentation-neutral input for an engineering
portal, such as the Astro/Starlight reference described below. By default each artifact must pass
release publication admission. Preview explicitly permits passing
unreleased exports. One artifact per package is accepted. Component
routes are scoped by vendor, package and tag/revision/snapshot digest;
document and API detail routes use hashed stable identities. The catalog
includes overview, API, architecture, traceability and evidence navigation,
a search index, inventoried Markdown source references and unique non-internal
API type candidates. Candidate routes do not assert official API support.

Markdown entries retain source path and hash, and API entries retain the
declaration line. README and README.pt-br locale metadata uses the project's
English canonical / Brazilian Portuguese translation convention; other
documents have unknown locale. This is not translation coverage or automatic
translation. Evidence contents and arbitrary implementation files are not
projected into document routes.

The catalog does not render Markdown, generate API member pages, fetch
sources, deploy or create the portal. A trusted portal build must verify
source bytes against hashes, escape all displayed values, apply disclosure
policy, and select the corresponding admitted artifact to render architecture,
traceability and evidence views. Only the catalog's generated route paths
may be used for routing; source paths are not output destinations.

## Portal content hydration

```bash
kcode docs:portal:content --preview knowledge.json > pages.json
kcode docs:portal:content knowledge.json > pages.json
```

The command hydrates one artifact against the current component checkout.
The complete scoped inventory must match before and after hydration.
Markdown bytes are checked against their recorded hashes; a mismatch
suppresses the page collection and fails the command. Direct public API
candidate and explicit API members are projected with signature/type,
PHPDoc, classification and source line, excluding internal or non-public
members. Non-method members expose their declared type, not hook bodies
or initializer expressions. Architecture and traceability reports remain
structured; evidence is metadata only. No source code or markup is executed.

The output is a presentation-neutral bundle, not HTML or a published site.
Build outside inventoried directories. Use a trusted immutable checkout
and inspect content for disclosure before publication. The reference
consumer under `examples/engineering-portal` illustrates an independent
static build; it is not a production Astro/Starlight application.

## Astro/Starlight presentation reference

The separate example under `examples/engineering-portal/starlight` consumes
trusted page bundles through generated Starlight Markdown collections.
It includes version navigation, API and engineering tables, native search,
source digest rechecks and a conservative Markdown AST policy. JavaScript
dependencies are scoped to that example. Visual identity is provisional;
full relative-link rewriting, localization, interactive graph layout,
trusted acquisition and deployment remain separate tasks.

## Interactive architecture presentation

The Starlight reference preparation emits a standalone SVG architecture explorer
from existing declaration and namespace reports. It retains unresolved references
in tables, scopes visible nodes, exposes cycle membership and existing metrics,
and optionally accepts a federation report matching the admitted artifact identities.
This presentation does not compute new dependency claims or certify evidence.

## Design and content experience

The portal supports explicit English and Brazilian Portuguese filename variants,
source-relative links within one component/version, and verified raster assets
under `docs/assets` (PNG, JPEG, WebP). The inventory includes these asset hashes;
page bundles add an optional assets list with base64 bytes and extension.
Hydration rejects digest/signature mismatches and enforces 2 MB per file and
20 MB aggregate limits. This is an additive inventory scope and bundle field;
regenerate previous exports when raster assets exist. No SVG or remote asset
hydration. Starlight uses a generated source map and content-addressed files.
Locale links do not translate text or certify translation coverage. Visual
identity tokens are provisional; no official logo has been verified.

## Limits

The commands do not execute examples (except `docs:examples:run`), check API or contract consistency,
validate every Markdown link and anchor, verify a release beyond its local
tag, correlate evidence, measure translation coverage or publish to a portal.
A passing structural gate is not a release certification.
