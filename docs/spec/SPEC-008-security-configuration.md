# SPEC-008: Declarative security configuration

**Version:** 1.1
**Status:** Normative
**Date:** 2026-12-08

## 1. Purpose

This specification defines the configuration document in which the owner declares the security providers of KaririCode Devkit: which providers are required and, for each provider, its version label, executable path, SHA-256 pin, time limit and output limit. It details the configuration part of requirement F-09 of [SPEC-005](SPEC-005-security-foundation.md).

## 2. Scope

Covers `SecurityConfiguration` in `src/Security/` and the [JSON Schema](../schema/security-configuration-1.0.schema.json) of the document. Both exist since 1.4.0.

`SecurityConfiguration::fromJson()` takes bytes, not a path. The caller bounds the file read and authenticates the source of the document: `TrustedPolicyLoader::configuration()` admits the bytes only against a SHA-256 the owner supplies ([SPEC-014](SPEC-014-security-orchestration.md)), and `kcode security:scan` and `kcode security:release` take the file and that digest as `--config` and `--config-sha256`. A manifest of an untrusted project must not be used as owner policy.

The parser evaluates no policy, registers no provider and provisions nothing.

## 3. Document

```json
{
  "schema_version": "1.0",
  "required": ["audit"],
  "providers": [
    {
      "id": "audit",
      "version": "1.2.3",
      "path": "/opt/trusted/audit",
      "sha256": "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
      "timeout_ms": 30000,
      "output_bytes": 1048576
    }
  ]
}
```

The pin of this example is illustrative. Never use it as a trusted digest.

For the original 1.0 document, the first three rows are the keys of the document, and the other six are the fields of a provider object:

| Field | Rule |
|---|---|
| `schema_version` | The string `1.0` or `1.1`. |
| `required` | A non-empty list of provider ids. Each id appears once and names an entry of `providers`. |
| `providers` | A list of 1 to 64 provider objects with unique ids. |
| `id` | Matches `[a-z][a-z0-9-]{0,63}`. |
| `version` | Matches `[A-Za-z0-9][A-Za-z0-9.+_-]{0,63}`. It is a declared label, not the verified output of the tool. |
| `path` | An absolute path of at most 4096 bytes, without empty segments, without `.` or `..` segments and without control bytes. The check is lexical. |
| `sha256` | 64 lowercase hexadecimal characters. |
| `timeout_ms` | An integer from 1 to 300000. |
| `output_bytes` | An integer from 1 to 16777216. |

### 3.1 Owner-governed Composer transport (1.1)

Version 1.0 remains closed and unchanged. Version 1.1 adds exactly one required
member, `composer_transport`, defined by the
[1.1 schema](../schema/security-configuration-1.1.schema.json):

- `{"mode":"direct"}`: no proxy.
- `{"mode":"proxy","endpoint":"https://proxy.example.invalid:443"}`: explicit
  HTTP or HTTPS proxy endpoint. The example is illustrative.

An endpoint must contain only a lowercase scheme, a canonical lowercase DNS
name or canonical IPv4/bracketed IPv6 address and an explicit decimal port
from 1 to 65535, without leading zeroes. Credentials, user information, paths,
queries, fragments, escapes, control bytes and ambiguous host representations
are refused. Parsing performs no DNS lookup. The proxy transports HTTPS
requests through CONNECT; TLS verification of the origin remains mandatory.
No transport option grants network access or changes the required controls.

## 4. Requirements

| ID | Requirement | Acceptance |
|---|---|---|
| CF-01 | The document is a JSON object with the exact keys for its supported version (sections 3 and 3.1). It holds at most 65536 bytes and is decoded to a depth of at most 16. | Malformed input, unknown fields, a wrong version and oversized input. |
| CF-02 | Duplicate decoded property names are rejected before any value is used. | Fixtures with a literal duplicate key and with an equivalent escaped key. |
| CF-03 | There are 1 to 64 providers with unique ids. `required` is not empty and holds unique references to registered providers. | Fixtures for an unknown reference and for a duplicate reference. |
| CF-04 | A provider has exactly the six fields of §3 with their types: a restricted id and version, an absolute lexical path without dot components, control bytes or empty segments, a lowercase SHA-256 and bounded integer budgets. | Fixtures for an invalid path, pin, type and boundary. |
| CF-05 | The parsed values are immutable and normalized: the providers and the required ids are in a deterministic order. | A manifest with reordered entries. |
| CF-06 | Parsing resolves no path, starts no process, installs nothing, reads no PHP of the project and interpolates no environment variable. | A provider whose executable does not exist is a valid declaration, and nothing is executed. |
| CF-07 | The owner controls the provenance of the document, and precedence fails closed. | `TrustedPolicyLoader` refuses bytes that do not match the SHA-256 the owner supplies (SPEC-014). No interface lets a project override the document. |
| CF-08 | Only authenticated 1.1 owner policy can declare the transport; version 1.0 cannot contain it. Unknown and malformed transport fields are refused. | Direct, proxy, unknown version, ambiguous endpoint, duplicate field and owner digest mismatch. |
| CF-09 | Proxy configuration is restricted to the two official Composer audit adapters, never ambient environment or an untrusted checkout. No TLS or policy overrides are permitted. | Provider isolation and hostile environment controls; real isolated proxy audit. |

## 5. Schema and runtime

The JSON Schema is an interchange contract. The runtime parser also rejects duplicate raw properties, including a name written with an equivalent escape, duplicate provider ids, unresolved references, oversized input and a JSON float where an integer is required. Integer semantics and regular expression engines can differ between a schema validator and PHP, so the runtime validation is authoritative. In 1.1, the runtime additionally checks the port range and canonical DNS and IP representation.

`required` is returned sorted, and `providers` is returned as a map sorted by id.

## 6. Acceptance

```bash
php bin/kcode test --filter=SecurityConfigurationTest
php tests/security-orchestrator.php
```

`SecurityConfigurationTest` holds the fixtures of CF-01 to CF-06, and `tests/security-orchestrator.php` checks the digest mismatch of CF-07.

The test class has no fixture with a wrong `schema_version` (CF-01) and none with more than 64 providers (CF-03). No check in the repository validates a configuration document against the JSON Schema.

## 7. References

- [ADR-015](../adr/ADR-015-declarative-security-configuration.md): the decision behind the declarative configuration.
- [SPEC-005](SPEC-005-security-foundation.md): the requirements of the foundation and its limits.
- [Unified security scan](../security/SECURITY-SCAN.md): how an owner writes the configuration for `kcode security:scan` and where its digest has to come from.
