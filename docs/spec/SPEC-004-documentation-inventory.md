# SPEC-004: Documentation source inventory

**Version:** 1.0
**Status:** Normative
**Date:** 2026-12-07

## Purpose

Provide a dependency-free, read-only source inventory for documentation
portals and other consumers, such as the KaririCode Engineering Portal. The
repository remains authoritative. The commands this specification describes
exist since 1.4.0.

## Contract

- Commands: `docs:discover` and `docs:verify`. No positional arguments.
- Output: UTF-8 JSON, `schemaVersion` 1.0, package {name, php}, sources and issues.
- Each source has a relative path, role and SHA-256 hash of file bytes.
- Sources are sorted by path using string ordering. No timestamps or absolute
  paths occur in successful reports.
- Fixed root files and extension allowlists under docs, src, tests, examples.
  ADR, SPEC and quality folders are classified without regard to case.
- Symlinks within the scanned scope are rejected; no source is executed.
- `docs:verify` returns 1 if minimum structural requirements fail;
  `docs:discover` reports such issues without failing. Operational errors
  fail both commands.
- Host execution; no new runtime dependency or toolchain provisioning.
- No implicit integration into existing mandatory quality gates.

## Independent checks

- `docs:lint` validates fenced blocks, a single ATX H1 in root READMEs and
  simple relative inline link destinations. It does not claim full Markdown
  parsing or anchor validation.
- `docs:provenance` binds the inventoried working-tree bytes to HEAD's
  regular Git blobs, rejects missing tracked inventory paths and untracked
  inventory sources, and emits the commit and object format. It requires
  Git and the project at the repository root. It does not verify release
  identity, signatures or the entire repository.
- Both checks return 1 when issues are present. Neither is implicitly
  enabled in existing gates.

## Extraction

The current extraction schema is 1.11. Each schema version below added fields
to the one before it; 1.4.0 is the first release with any of them.

- `docs:extract` lists named PHP class, interface, trait and enum declarations
  with fully qualified name, kind, source location and file hash. Schema 1.1
  adds declared modifiers, raw attributes, PHPDoc, explicit `@internal` marker
  and directly declared methods (visibility, signature, parameter-list text,
  return-type text and by-reference status). No inherited API or contractual
  public support is inferred. Schema 1.2 adds structured parameter details:
  name, position, line, raw type, reference and variadic flags, default presence
  and raw expression, attributes, promotion and modifiers. No defaults are evaluated.
  Schema 1.3 adds directly declared properties, class constants and enum cases,
  with raw types, modifiers, attributes, PHPDoc, values and source declarations.
  Property hook blocks are retained as raw source; no individual hook signatures
  or inherited members are inferred.
  Schema 1.4 adds direct extends, implements, trait-use groups with raw
  adaptation blocks and source lines, and enum backing types. Names remain
  lexical; schema 1.5 adds a separate `resolvedRelationships` object for direct
  class-like names using namespace and import aliases, including grouped imports.
  Schema 1.6 adds native member type resolutions aligned by method, parameter
  and member index, preserving original declarations and composition operators.
  Builtins, class-like names and contextual atoms are distinguished; static
  and unresolved trait-dependent self/parent remain unbound. Complete means
  lexical atom resolution only. Target existence, PHPDoc types, adaptation
  semantics are not inferred.
  Schema 1.7 adds a hierarchies array aligned with symbols, containing
  deduplicated reachable classes, interfaces and traits in deterministic
  depth-first order. Case-insensitive identity, missing inventory targets,
  ambiguous declarations, target kind mismatches and cyclic back edges
  are accounted for. Complete indicates absence of traversal issues only.
  Schema 1.8 adds `methodCompositions` aligned with symbols, selecting known
  directly declared, inherited and unadapted trait methods with source identity.
  Own methods precede traits, which precede inherited methods; private parent
  methods are excluded. Uncertain composition (including unsupported adaptations,
  collisions, ambiguous interface declarations and abstract-trait interactions)
  yields diagnostics and only direct methods, or none for ambiguous roots.
  Complete is scoped selection, not PHP semantic validity. No property/constant
  composition, signature compatibility or implemented-interface synthesis.
  Schema 1.9 adds `namespaceContext` and `declaredName` for method provenance,
  with bounded trait precedence, alias and visibility adaptations. Qualified
  insteadof supports one directive per method and multiple exclusions per
  directive. Qualified aliases may reference excluded methods; unqualified
  aliases require a unique original provider. Unsupported or ambiguous rules
  retain the conservative direct-method-only fallback.
  Schema 1.10 retains final method flags, supports final trait adaptations
  and diagnoses known final parent overrides. It adds conservative direct
  and parent property/constant selection and a direct API candidate inventory
  with explicit `@api`/`@internal` markers and PHPDoc-presence counts.
  Trait/interface property composition, promoted properties, abstract
  requirement compatibility and contractual API certification are excluded.
  Schema 1.11 adds individual property hook headers and body-form flags,
  method static and reduced visibility override diagnostics, and line-oriented
  PHPDoc tag inventories. Hook bodies and PHPDoc type expressions remain opaque;
  full signature and abstract requirement compatibility are not certified.
- `docs:examples` inventories closed PHP-labelled fences and inventoried PHP
  files under docs and examples, returning path, inclusive line span,
  extracted-byte hash and native tokenizer parse status.
- Neither command executes PHP source. Parsed does not mean compiled or
  executed. Invalid examples are diagnostic, not a release gate.

## Opt-in quality gates

- `docs:coverage` emits candidate/documented/undocumented counts, a percentage
  (null on empty scope) and missing declarations. Optional `--min=0..100`
  compares the exact ratio; a positive threshold fails on empty scope.
- `docs:examples:verify` fails on invalid tokenizer syntax; `--require-complete`
  additionally fails on fragments. Neither command executes examples.
- `docs:examples:run` (since 1.6.0) is outside this inventory boundary: it runs
  the examples, and with them the project's code, as ADR-025 decides.
- Both emit `schemaVersion` 1.0 JSON and exit 1 for gate issues; no default
  quality pipeline changes.
- `docs:references` checks simple local Markdown anchors in a bounded ASCII ATX
  profile, reports checked/skipped counts and missing anchors.
- `docs:quality` aggregates structure, lint, references, coverage and example
  verification with optional provenance, `--min` and `--require-complete`.
  It returns 1 for any gate issue. No implicit pipeline integration.

## Declaration architecture

- `docs:architecture` emits nodes, evidence-bearing edges,
  distinct internal fan-in/fan-out, external/ambiguous target counts and
  strongly connected components representing cycles.
- Edges are limited to declared relationships and resolved native type atoms.
  Builtins, self-type references and unresolved contextual atoms are excluded.
  Duplicate declarations are reported as ambiguous and excluded as sources.
- The command is diagnostic and does not certify runtime dependencies,
  architectural conformance or dependency package ownership.
- The current architecture schema, 1.1, adds to 1.0 exact namespace aggregation, namespace SCCs,
  distinct-neighbor instability and class/interface abstractness with null
  undefined ratios. Optional repeated `--forbid=Source:Target` rules reject
  internal namespace-prefix dependency edges and return 1 on violations.
  Without rules the command remains diagnostic.

## Explicit traceability

- `docs:traceability` emits `schemaVersion` 1.0 inventory of specification,
  decision, evidence and test files, interface declarations and resolved
  explicit directional links from `docs/traceability.json`.
- Manifest `schemaVersion` 1.0 has a links list; each link has a relation
  (implements, specifies, decides, verifies, documents, supports) and
  from/to endpoints {kind: file|symbol, id: string}. File IDs match the
  inventory exactly; symbol IDs match unique named declarations without
  regard to case. Resolved endpoints carry path, role, SHA-256 and nullable
  declaration line. Missing/ambiguous endpoints, invalid relations, self
  links and duplicate links fail the gate. A missing manifest is allowed
  unless `--require-manifest` is supplied.
- Link resolution does not prove the declared relation or evidence validity.

## Canonical knowledge interchange

- `docs:export` emits `schemaVersion` 1.0 envelope with package, source count,
  `inventorySha256`, `sectionsSha256`, ordered section manifest and section
  reports. Each manifest entry has name, `schemaVersion` and sha256 of
  compact PHP JSON with `JSON_UNESCAPED_SLASHES` and `JSON_THROW_ON_ERROR`.
- Sections: inventory, declarations, architecture, traceability,
  examples, lint, references; optional provenance with `--provenance`.
- Gate issues are aggregated with section labels, passed is false and
  exit 1 is returned. Operational errors abort. Before/after inventory
  equality guards against observed mutation; immutable checkout required.
- Git revision is null unless provenance is requested. A recorded revision
  does not by itself establish successful provenance or release identity.
  No timestamps, signature, source execution or publication side effects.

## Knowledge consumer and publication contract

- `docs:export --release=TAG` implies provenance and includes release schema 1.0
  with tag, revision and issues. The exact local `refs/tags/TAG` peeled commit
  must equal the inspected revision. No remote or signature claim.
- `docs:export:verify FILE` checks the supported envelope, section versions,
  manifest digests, inventory identities, federation rows, gate statuses
  and recorded revision/release consistency; `--publication` additionally
  requires successful recorded provenance and release identity.
- `docs:federate FILE...` admits one passing export per package, indexes
  declarations and resolves outside-inventory edges against unique owners.
  `--publication` applies the same admission profile to every artifact.
  No automatic retrieval, trusted-source authentication, full nested schema
  validation, cross-version resolution or publication side effects.

## Graph metrics, traceability coverage and evidence digests

- Namespace distance is abs(abstractness + instability - 1), null when
  either ratio is undefined; compute before rounding.
- Federation schema 1.1 includes `componentGraph` nodes, distinct incoming and
  outgoing component counts, reference edges and SCCs.
- `docs:traceability:coverage [`--strict`]` counts explicit implementation/test
  links to specifications and interfaces. Strict requires both links per
  target and nonempty scope; this is not proof of semantic compliance.
- `docs:evidence:verify [`--strict`]` checks `docs/evidence-manifest.json` pinned
  SHA-256 digests against inventoried evidence files. Strict requires a
  manifest and at least one checked artifact. No evidence execution.

## Portal catalog profile

- `docs:portal FILE...` emits `schemaVersion` 1.0 components, routes, search,
  passed and issues. Publication admission is mandatory unless `--preview`
  is explicit. One admitted artifact per package, deterministic sorted routes.
- Component identity includes package, tag/revision/snapshot digest and
  artifact SHA-256. Routes are version-scoped; detail identities are hashes.
- Document entries are inventoried Markdown overview/translation/document/
  specification/decision files; API entries are uniquely named non-internal
  explicit API or candidate declarations. Evidence files are not document routes.
- Source path/hash/line and known README locales are metadata only.
  Consumer rendering, source retrieval, localization and deployment are excluded.
- `docs:portal:content [`--preview`] FILE` hydrates one admitted export against
  the current checkout. Inventory equality is checked before/after;
  Markdown content is hash-checked. Output schema 1.0 contains catalog,
  pages, passed and issues; no pages on failure. Direct public non-internal
  API members, structured architecture/traceability and evidence metadata
  are projected. No execution or publication.
- Inventory additionally accepts PNG/JPG/JPEG/WebP under `docs/assets` with
  asset role. Portal content schema 1.0 gains optional assets records
  (path, sha256, extension, base64), bounded by per-file/aggregate size and
  raster signature checks. Failure suppresses all pages/assets. No SVG.
- Locale metadata recognizes explicit .en.md/.pt-br.md suffixes. The reference
  presentation remaps relative references within one component/version using
  verified sources. Translation and official branding remain separate.

## Non-goals

Release certification, full semantic Markdown analysis, example execution,
full public API extraction and evidence certification are out of scope.
