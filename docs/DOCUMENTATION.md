# Documentation sources and verification

[Handbook](README.md) · [README standard](README-STANDARD.md) · [CLI](CLI.md)

Status: unreleased. The DevKit owns reusable verification mechanisms; the
portal owns rendering, aggregation, release resolution and localization.
Component repositories remain the canonical source of technical content.

## Commands

Run in a trusted Composer project (or a subdirectory):

```bash
kcode docs:discover > documentation-inventory.json
kcode docs:verify > documentation-verification.json
```

Both commands run on the host without toolchain provisioning, regardless of
the Docker setting. Output is JSON with schemaVersion 1.0, package name and PHP
constraint, sorted repository-relative paths, roles, SHA-256 hashes and issues.
The inventory includes root documentation and selected text/source files
under docs, src, tests and examples. ADR/adr and SPEC/spec are classified
case-insensitively. Symlinks in the scanned scope are rejected.

Discovery succeeds even when the report lists missing required documents.
Verification returns exit 1 for a missing README.md, LICENSE, composer.json,
invalid package name or missing PHP constraint. Malformed metadata, read
errors and invalid arguments also fail. This is a minimum structure gate,
not a general Markdown linter or correctness proof.

## Provenance and boundaries

Hashes identify the bytes read from the working tree, not a Git commit. A
consumer must acquire a pinned checkout and independently record its commit
and release mapping. Do not hash a concurrently edited checkout. No PHP
source, examples or test files are executed by these inventory operations.
Normal kcode project discovery still assumes trusted project configuration.
No generated files are written by the commands themselves.

## Further gates

Planned, not implemented: executable example validation, API/contract
consistency, Markdown links and anchors, release provenance, evidence
correlation, translation coverage and integration with portal publication.
Do not use the structural gate as a release certification.
