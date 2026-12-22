# ADR-035: `kcode quality` checks declared configuration

**Status:** Accepted (unreleased)
**Date:** 2026-12-21

## Context

`kcode config:providers` checks that the namespace, the defaults and the schema
of each `ConfigProvider` agree with each other (KaririCode Specification §31.1).
As a command of its own it runs only where a project remembers it. Three
components declare a provider; most projects declare none, which is not a
defect (the Specification asks for no provider).

## Decision

- `kcode quality` runs the check as `config-providers`, after Psalm and before
  PHPUnit, through `ConfigProvidersRunner` and the script the command uses.
- **Applicability is read, not run.** The step applies when a source file
  implements the contract. Otherwise the report says that it does not apply:
  a line of the text report, and a `skipped` entry whose `output` holds the
  reason in the JSON report. The schema stays 1.0.
- **Three outcomes stay apart.** Exit code 0 is a pass, 1 a disagreement and
  2 a provider that could not be asked. The last two fail the pipeline.
- The check runs project code in a process of its own, with the trust that
  PHPUnit and the static analysers already need in this pipeline (ADR-010). Its
  messages name keys and types, never values.

## Consequences

- A project whose providers disagree fails `kcode quality` after it adopts the
  release: correct the declaration the message names.
- A pass is evidence about the declaration only. That components compose, and
  that they work with real servers, is shown by tests that boot them; the
  ecosystem lab (`KaririCode-PHP/examples`, `labs/ecosystem-integration`) does.

## Alternatives

- **Leave it a separate gate:** each workflow must add it, and the components
  that need it are the ones that would forget.
- **Fail a project without a provider:** the Specification does not ask for one.
- **Collisions between components:** a project installs what it composes, and
  `ConfigurationBuilder` refuses two owners of a namespace when it builds.
