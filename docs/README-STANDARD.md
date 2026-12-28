# README Standard

Every repository of the KaririCode ecosystem opens with a README in the same
layout, so readers discover its purpose, practical possibilities and
adoption path without needing to inspect the implementation first.
The README is the component's technical introduction, not a replacement
for its tutorials, guides, API reference or evidence records.
The layout follows the [Standard Readme specification][standard-readme],
[GitHub's guidance on READMEs][github-readme] and KaririCode Specification
(§17: documentation; §26: consistent headings, an example near the
top, tables for reference material), with the adaptations listed at the end.
The *Limits* and *Compatibility* sections follow §17.4 and §32.3.
The capability-first additions below implement the proposed E-101 of
[Specification #55](https://github.com/KaririCode-PHP/specification/issues/55);
they are unreleased until the corresponding normative and DevKit revisions
are admitted.

## Layout

```text
# KaririCode <Name>                 title
<badges>                            one per line
<tagline>                           one sentence, at most 120 characters
<introduction>                      one or two short paragraphs: problem, scope, what a developer can build
[Português](README.pt-br.md)        only when a translation exists

## Contents                         when the README passes 100 lines
## Status                           unreleased code and placeholders
## Overview                         implemented libraries, optional elsewhere: approach, use cases, boundaries
## Features                         implemented libraries, optional elsewhere: functional families, integrations
## Requirements
## Installation
## Usage
## <topic sections>                 the component's own subjects, in reading order
## Limits                           what the package does not do or support, its known weaknesses
## Architecture                     optional
## Ecosystem                        optional: where the package sits among the others
## Errors                           when the package throws its own exceptions
## Conformance                      libraries: Spec, ARFA and ASVS levels
## Compatibility                    libraries: what a version number promises
## Upgrading                        optional: migration from an earlier major
## Development
## Documentation                    when docs/ exists
## Security
## Contributing
## Changelog                        when CHANGELOG.md exists
## License                          always the last section
```

## Rules

A library is *implemented* when its repository holds the code of a Composer
package of any `type` but `project`, released or not. A command-line tool such
as Devkit is one; an application that is deployed, a website, an image or a
study is not (Spec §17.2).

| Part | Rule |
|---|---|
| Title | `KaririCode` and the component's name: the words of a hyphenated package name (`circuit-breaker` → Circuit Breaker), the established spelling of a one-word name (DataFlow, EventLoop, GraphQL). The package name `kariricode/<name>` appears in Installation. Only the title is an H1. |
| Badges | CI (the GitHub Actions badge of `ci.yml`), the Packagist version (published packages only), PHP (the `composer.json` constraint), the license, and the ARFA and ASVS levels declared in `extra.kariricode`. No badge carries a number that goes stale, such as tests, coverage or MSI: those live in the quality document. |
| Tagline | One sentence, at most 120 characters, saying what the package does. The `composer.json` description may say more: Packagist searches it. |
| Introduction | One or two short paragraphs before the first section: the problem, the scope, what a developer can build with the library, and whether it needs a framework or a running service. One more line may say that the library is unreleased, experimental or discontinued. Concrete tasks, not promotional adjectives. No release notes, gate results, evidence digests, review status or lists of types: those go to Conformance, the CHANGELOG and the quality record. |
| Overview | Required for implemented libraries, optional elsewhere: the approach, what the library does in terms of developer needs, representative use cases with the capability that serves each, and the boundaries: what it integrates with, what stays the application's work and, when there is one, the KaririCode package that covers the neighbouring need. |
| Features | Required for implemented libraries, optional elsewhere: every functional family, which is the set of public types (those that are not `@internal`) or commands that serve one need, and every supported integration, with the distinctions that change a choice, in grouped bullets or a capability matrix. A public type or command that fits no family shows that one is missing. Each family has a link, there or in Documentation, to its guide, example or reference, and an experimental one is marked. |
| Headings | Sentence case, no numbers, the standard names above as written. Component sections keep their own names. |
| Contents | A list linking every H2, in READMEs longer than 100 lines. GitHub also shows an outline. |
| Requirements | PHP, extensions and runtime packages, from `composer.json`. |
| Installation | The `composer require` line; for a package that is not on Packagist, the `repositories` entry it needs first. |
| Usage | The first complete example a reader can paste and run, using the actual public API, exact prerequisites and an asserted result; `kcode docs:examples:run` runs it. Add representative scenarios and link to how-to guides when helpful. An example that needs a running service opens with `// illustrative` and names the service (Spec §17.3); it is not executed evidence. |
| Limits | What the package does not do, what it does not support and its known weaknesses, each with the issue or decision record that tracks it (Spec 4.5.0 §17.4). |
| Status | A library with no release tag says so in one short paragraph: what works today, what is experimental and what is planned, with a link to what tracks it. It may leave Usage out until its API settles (Spec §17.2). No gate results, and no claim of admission or production readiness from a tutorial that runs or a green CI. |
| Errors | The exception classes and their codes; for a command-line tool, its exit statuses. |
| Conformance | The Spec version, the ARFA and ASVS levels, the ASVS requirement map in `SECURITY.md` and the quality record in `docs/quality/`, which an unreleased library adds with its first release. |
| Compatibility | What a version number promises: the `@api` types it covers, the `@experimental` and `@internal` ones it does not, what it never covers (message texts, performance, cache formats), and the decision record that set it (Spec 4.5.0 §32.3). A command-line tool promises its commands, options, exit statuses, settings and documents instead of types. |
| Development | The repository's Composer scripts; the tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`). |
| Security | How to report a vulnerability (`SECURITY.md`). A component's own security behaviour also goes here. |
| Contributing | `CONTRIBUTING.md`, where to ask (issues), and that pull requests must pass the gates. |
| License | One line, the same in every repository: `[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework`. The specification adds the CC BY 4.0 exception of its ARFA text. |
| Links | Relative for files in the repository; no link to a page that does not exist. |
| Language | English (Spec §17). A translation is `README.pt-br.md`, same layout, headings translated: Sumário, Situação, Visão geral, Recursos, Requisitos, Instalação, Uso, Limites, Arquitetura, Ecossistema, Erros, Conformidade, Compatibilidade, Atualização, Desenvolvimento, Documentação, Segurança, Contribuição, Histórico de mudanças, Licença. Each file links the other below the description. |

A placeholder repository, one that holds no code yet, has the title, the
tagline, a **Status** section and the license. Status says what the name was
reserved for, which packages cover that ground today and, when a design exists,
what is planned, as planned. The other sections and documents start with its
first code.

## Editorial review

A reader should be able to answer the first four questions after scanning the
introduction, Overview and Features, before reading Installation, and the
fifth by the end of Limits:

| Review question | Accept when |
| --- | --- |
| What is this component for? | The introduction names its problem, scope and concrete applications. |
| What can I build with it? | Representative scenarios explain the useful outcomes, not just class names. |
| What does it actually support? | Each functional family, integration and distinction that changes a choice is covered and traceable to the current public API or source evidence. |
| How does it fit my project? | The relevant framework independence, dependencies, adapter choices and integration boundaries are explicit; the reader knows the prerequisites. |
| Can I trust the claims and get started? | Usage runs, limits and maturity are clear, quantitative or competitive claims link to evidence, and the rest of the API has a navigable reference. |

Record each applicable finding against one named revision in the manual G2
review (Spec §29.3). The quality record keeps the decision, with the reviewer,
the date and that revision, which is earlier than the commit that records it. A
later change to what the reviewer judged needs a new decision (Spec §29.4). A
heading, a passing syntax check or a word count does not decide whether the
content is adequate. Use the existing documentation commands for mechanical
evidence and the `docs:examples:run` gate for execution; do not mark
unavailable external services as executed.

For a focused package, a short list of a few capabilities and a single
scenario can be sufficient. For a broad package, group by functional
family, use a comparison table where it helps a choice, and show a
representative example for each material adoption path when practical.
Place detailed API tables, tuning, protocols, migration instructions and
long tutorials in their appropriate documents. Preserve useful information
by linking or moving it instead of simply deleting it. Keep the contents,
canonical order, compatibility, security and evidence links.

For example, a polyglot persistence library should distinguish key-value,
document and search workloads; explain the supported engines and drivers
within each family; map them to sessions, write models, search or event
processing; and disclose cross-store consistency boundaries. It should
not present them as one interchangeable database API. The
[NoSQL candidate](https://github.com/KaririCode-PHP/nosql/blob/21a8687894f35f58d336bd058a99ce09a8e15948/README.md)
illustrates this presentation, not proof of release admission.

## GitHub About

The About box of each repository repeats the README header, so the
organization page, GitHub search and Packagist describe a package the same way.

| Field | Rule |
|---|---|
| Description | The README tagline, verbatim. |
| Website | The Packagist page (`https://packagist.org/packages/kariricode/<name>`) when the package is on Packagist. A project links the site it serves (the tutorial: kariricode.club). Otherwise empty. |
| Topics | `kariricode` and `kariricode-framework` on every repository. Libraries add `php`, `php-library` and the PHP version of the `composer.json` constraint (`php84`); the devkit, the examples, the tutorial and the benchmark add `php` and the version when they declare one; placeholders add `placeholder`. Then the component's own topics, from the `composer.json` keywords: lowercase and hyphenated, without repeating the brand, the specs or the version, and a PSR topic (`psr-7`) only when the package implements or bridges that PSR. GitHub accepts at most 20. |

## Adaptations of Standard Readme

- **Short description.** Standard Readme asks for the package manager's
  description, under 120 characters. Here the tagline is the short form and
  `composer.json` keeps the longer text Packagist searches.
- **Background.** Its place, before installation, is taken by Overview and
  Features.
- **Extra sections.** Limits, Architecture, Ecosystem, Errors, Conformance,
  Compatibility, Upgrading, Development, Documentation, Security and Changelog
  are fixed extra sections, in this order, between the component's sections
  and Contributing.
- **Installation.** Named Installation rather than Install.

## Skeleton

````markdown
# KaririCode Example

[![CI](https://github.com/KaririCode-PHP/example/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/example/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)

One sentence that says what the package does.

One or two short paragraphs: the problem, the scope, what a developer can
build with it, and whether it needs a framework or a running service.

## Overview

Explain the approach, the use cases with what serves each, and the boundaries.

## Features

- Group the actual public capabilities and link to their guides.
- State supported integrations and important distinctions.

## Requirements

- PHP ^8.4

## Installation

```bash
composer require kariricode/example
```

## Usage

```php
// the first example a reader can run
```

## Limits

State the unsupported cases and link to their decision records.

## Conformance

Name the declared specification and levels; link the quality record.

## Compatibility

State the public API promise, exclusions and decision record.

## Development

```bash
composer check
```

## Security

Report vulnerabilities privately, as [SECURITY.md](SECURITY.md) describes.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
````

## References

- [Standard Readme specification][standard-readme]
- [GitHub Docs: About READMEs][github-readme]
- KaririCode Specification, §17 (Documentation Standard) and §26
  (Output Aesthetics)

[standard-readme]: https://github.com/RichardLitt/standard-readme/blob/main/spec.md
[github-readme]: https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/about-readmes
