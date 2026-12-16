# README Standard

Every repository of the KaririCode Framework opens with a README in the same
layout, so a reader finds the same things in the same place in each of them.
The layout follows the [Standard Readme specification][standard-readme],
[GitHub's guidance on READMEs][github-readme] and KaririCode Specification
V4.3.3 (§17: English prose; §26: consistent headings, an example near the
top, tables for reference material), with the adaptations listed at the end.
The *Limits* and *Compatibility* sections come from Specification 4.5.0 (§17.2,
§17.4, §32.3), a release candidate.

## Layout

```text
# KaririCode <Name>                 title
<badges>                            one per line
<tagline>                           one sentence, at most 120 characters
<long description>                  optional: a paragraph or two
[Português](README.pt-br.md)        only when a translation exists

## Contents                         when the README passes 100 lines
## Status                           unreleased code and placeholders
## Overview                         optional: the problem and the approach
## Features                         optional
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

| Part | Rule |
|---|---|
| Title | `KaririCode` and the component's name: the words of a hyphenated package name (`circuit-breaker` → Circuit Breaker), the established spelling of a one-word name (DataFlow, EventLoop, GraphQL). The package name `kariricode/<name>` appears in Installation. Only the title is an H1. |
| Badges | CI (the GitHub Actions badge of `ci.yml`), the Packagist version (published packages only), PHP (the `composer.json` constraint), the license, and the ARFA and ASVS levels declared in `extra.kariricode`. No badge carries a number that goes stale, such as tests, coverage or MSI: those live in the quality document. |
| Tagline | One sentence, at most 120 characters, saying what the package does. The `composer.json` description may say more: Packagist searches it. |
| Headings | Sentence case, no numbers, the standard names above as written. Component sections keep their own names. |
| Contents | A list linking every H2, in READMEs longer than 100 lines. GitHub also shows an outline. |
| Requirements | PHP, extensions and runtime packages, from `composer.json`. |
| Installation | The `composer require` line; for a package that is not on Packagist, the `repositories` entry it needs first. |
| Usage | The first example a reader can paste and run; `kcode docs:examples:run` (since 1.6.0) runs it. |
| Limits | What the package does not do, what it does not support and its known weaknesses, each with the issue or decision record that tracks it (Spec 4.5.0 §17.4). |
| Status | Code with no release yet says so, and may leave Usage out until its API settles. |
| Errors | The exception classes and their codes. |
| Conformance | The Spec version, the ARFA and ASVS levels, the ASVS requirement map in `SECURITY.md` and the quality document in `docs/quality/`. |
| Compatibility | What a version number promises: the `@api` types it covers, the `@experimental` and `@internal` ones it does not, what it never covers (message texts, performance, cache formats), and the decision record that set it (Spec 4.5.0 §32.3). |
| Development | The repository's Composer scripts; the tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`). |
| Security | How to report a vulnerability (`SECURITY.md`). A component's own security behaviour also goes here. |
| Contributing | `CONTRIBUTING.md`, where to ask (issues), and that pull requests must pass the gates. |
| License | One line, the same in every repository: `[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework`. The specification adds the CC BY 4.0 exception of its ARFA text. |
| Links | Relative for files in the repository; no link to a page that does not exist. |
| Language | English (Spec §17). A translation is `README.pt-br.md`, same layout, headings translated: Sumário, Situação, Visão geral, Recursos, Requisitos, Instalação, Uso, Limites, Arquitetura, Ecossistema, Erros, Conformidade, Compatibilidade, Atualização, Desenvolvimento, Documentação, Segurança, Contribuição, Histórico de mudanças, Licença. Each file links the other below the description. |

A placeholder repository, one that holds no code yet, has the title, the
tagline, a **Status** section saying what the name was reserved for and which
packages cover that ground today, and the license.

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
- KaririCode Specification V4.3.3, §17 (Documentation Philosophy) and §26
  (Output Aesthetics)

[standard-readme]: https://github.com/RichardLitt/standard-readme/blob/main/spec.md
[github-readme]: https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/about-readmes
