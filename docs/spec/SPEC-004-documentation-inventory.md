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

## Non-goals

Git commit verification, semantic Markdown analysis, example execution,
API extraction and evidence certification are separate future gates.
