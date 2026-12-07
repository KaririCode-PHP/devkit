# SPEC-004: Documentation source inventory

Status: proposed — unreleased.

## Purpose

Provide a dependency-free, read-only source inventory for the KaririCode
Engineering Portal. The repository remains authoritative.

## Contract

- Commands: docs:discover and docs:verify. No positional arguments.
- Output: UTF-8 JSON, schemaVersion 1.0, package {name, php}, sources and issues.
- Each source has a relative path, role and SHA-256 hash of file bytes.
- Sources are sorted by path using string ordering. No timestamps or absolute
  paths occur in successful reports.
- Fixed root files and extension allowlists under docs, src, tests, examples.
  ADR, SPEC and quality folders are classified without regard to case.
- Symlinks within the scanned scope are rejected; no source is executed.
- docs:verify returns 1 if minimum structural requirements fail;
  docs:discover reports such issues without failing. Operational errors
  fail both commands.
- Host execution; no new runtime dependency or toolchain provisioning.
- No implicit integration into existing mandatory quality gates.

## Independent checks

- docs:lint validates fenced blocks, a single ATX H1 in root READMEs and
  simple relative inline link destinations. It does not claim full Markdown
  parsing or anchor validation.
- docs:provenance binds the inventoried working-tree bytes to HEAD's
  regular Git blobs, rejects missing tracked inventory paths and untracked
  inventory sources, and emits the commit and object format. It requires
  Git and the project at the repository root. It does not verify release
  identity, signatures or the entire repository.
- Both checks return 1 when issues are present. Neither is implicitly
  enabled in existing gates.

## Non-goals

Release certification, full semantic Markdown analysis, example execution,
API extraction and evidence certification are separate future gates.
