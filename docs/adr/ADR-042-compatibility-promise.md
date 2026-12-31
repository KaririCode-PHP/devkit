# ADR-042: What a version number of kcode promises

**Status:** Accepted — amended by [ADR-045](ADR-045-php-types-are-internal.md)
**Date:** 2026-12-28

## Context

The changelog says that Devkit follows Semantic Versioning, and no document says what the version
covers. §32.3 of the KaririCode Specification asks for that statement, because Semantic Versioning
promises nothing until a component says what its public API is.

The tiers of §32.3 (`@api`, `@experimental`, `@internal`) are written for the PHP types of a library.
Projects, workflows and agents use `kcode` through its command line, and no guide asks anyone to call its
classes. Three facts of the 1.x releases shape what can be promised:

- Minor releases refused input that an earlier one accepted by mistake: surplus arguments of
  `complexity` and `sbom` in 1.5.0, settings of another type in 1.7.0.
- What a check finds moves without a change of its command. The tools come from Composer within a
  constraint, and the budgets and performance rules come from the bundled Specification
  ([ADR-024](ADR-024-specification-manifest.md),
  [ADR-028](ADR-028-performance-rules-from-the-specification.md)).
- The JSON documents and the tool list of the MCP server are already contracts
  ([ADR-020](ADR-020-agent-integration.md)).

## Decision

Within a major version, a release keeps what the guides document for these surfaces:

| Surface | What a release keeps |
|---|---|
| Commands and options | The name, the meaning and the exit statuses |
| Settings of `devkit.php` and environment variables | The name, the accepted values and the meaning |
| JSON documents | Each field, under the same schema version; a new field may appear, and a removed or changed one needs a new schema version |
| Tools of `kcode mcp` | The name, the arguments and the command each one runs |
| `devkit.php` and `devkit.lock` committed by a project | A file that holds only documented settings and values, and that an earlier release of the major version accepted, stays accepted |

A minor release may add a command, an option, a setting, a field or a check. It may also refuse an input
that no guide documents and that an earlier release ignored, such as a setting of the wrong type (§31.1,
E-095); the changelog then names the input and says how to upgrade. A covered element is removed or renamed
only by a major release, after a minor release announced it in a *Deprecated* entry of the changelog with
its replacement.

The promise does not cover:

- the text of messages, help and human output: a script reads the exit status or `--json`;
- what `kcode` generates in `.kcode/`, its caches included;
- what a check finds: the default constraints of the tools, the rules of a quality profile and the rules
  and budgets of the bundled Specification may report more in a minor release. A project pins the tools
  with `devkit.lock` and its own rules with `cs_fixer_rules`, `rector_sets` or root configurations;
- performance;
- what is marked experimental: `adoption:review`, `evidence mutation-orchestrator` and
  `evidence architecture-policy-check`;
- the PHP types under `KaririCode\Devkit\`. They carry no tier, so §32.3 calls them candidates: published,
  never promised.

The promise starts with the release that carries this decision.

## Consequences

- The README states the promise in its *Compatibility* section and links to this record.
- The review of a release compares the commands, options, settings and documents it changes with this
  record. No gate does that comparison.
- 1.15.0 refuses a wrong `tools` entry and an unknown value of `KCODE_DOCKER` and `KCODE_NO_PROVISION`.
  Under this decision that is a minor release with an upgrade note.
- A supported PHP API, if one is ever wanted, starts by giving its types a tier.

## Alternatives

- **Give every PHP type a tier, as `kariricode/parser` does:** it would promise the classes, which no guide
  asks anyone to call, and say nothing about the command line, which is how `kcode` is used.
- **Promise the findings of a check:** it would freeze the tools and the Specification for a whole major
  version. `devkit.lock` already gives a project the versions it chose.
- **Leave the scope to Semantic Versioning alone:** a consumer could not tell a covered change from an
  uncovered one.
