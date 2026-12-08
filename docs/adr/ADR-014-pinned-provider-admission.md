# ADR-014: Pinned provider admission

Status: Proposed; Linux host implementation candidate. Date: 2026-12-08.

## Context

The bounded executor controls execution but does not authenticate binaries. Legacy binary resolution can use project vendor directories or PATH; this is not sufficient for future security providers. A matching checksum verifies selected bytes, not publisher identity.

## Decision

Add an explicit admission step before bounded provider execution. A trusted caller supplies a canonical absolute Linux path and lowercase SHA-256 digest obtained through an independently trusted channel. Reject invalid pins, absent files, noncanonical paths, nonregular or nonexecutable files, setuid/setgid and group/world writable files, and sizes outside 1–512 MiB (byte-level lower bound: one byte). Compare selected file metadata before and after hashing. Deny changed, unreadable or digest-mismatched files. Do not search PATH or provision a substitute. Keep the operational outcome distinct from admission.

Use only a protected installation directory and trusted caller/runtime. The digest must not be derived from an untrusted checkout or simply computed from the candidate and accepted. Existing legacy commands remain unchanged.

## Consequences and limits

This is integrity admission, not complete executable provenance. Path-based verification and later spawning have a TOCTOU window; metadata comparisons are diagnostic, not race-free authentication. Directory ownership, ACLs, hard links, dynamic loaders, interpreters, libraries, environment, configuration, and provider arguments are not authenticated. Hashing is not covered by the executor deadline. No safe installation, signature verification, version discovery, registry, network retrieval or sandbox is implemented. Use an independently protected, immutable installation; if an attacker can modify the file or directory, do not use this primitive as a security boundary.

Future provisioning must obtain a trusted release identity, authenticate the artifact, stage it in protected storage, verify the digest and relevant dependencies, and admit it without automatic fallback. See [SPEC-007](../spec/SPEC-007-provider-admission.md).
