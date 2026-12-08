# SPEC-008: Declarative security configuration

Version: draft 0.1. Partial P0.9 / F-09. See [schema](../schema/security-configuration-1.0.schema.json).

| ID | Contract | Acceptance |
|---|---|---|
| CF-01 | JSON object, schema_version 1.0, exact keys, maximum 65536 bytes and decode depth 16 | Malformed, unknown fields, wrong version and oversized input |
| CF-02 | Reject duplicate decoded property names before using values | Literal and escaped equivalent key fixtures |
| CF-03 | 1–64 providers, unique IDs; nonempty required list, unique references to registered providers | Unknown and duplicate reference fixtures |
| CF-04 | Exact provider fields and types; restricted ID/version; absolute lexical path without dot components, control bytes or empty segments; lowercase SHA-256; bounded integer budgets | Invalid path, pin, type and boundary fixtures |
| CF-05 | Immutable normalized values; deterministic provider and required order | Reordered manifest fixture |
| CF-06 | Parsing does not resolve paths, spawn, install, read project PHP or interpolate environment | Missing executable accepted as declaration; no execution |
| CF-07 | Owner-controlled provenance and fail-closed precedence | Future loader and policy engine; no project override interface exists yet |

JSON Schema is an interchange contract. Runtime additionally rejects duplicate raw properties (including equivalent escaped names), duplicate provider IDs, unresolved references, oversized input and JSON floats where integers are required. JSON Schema integer semantics and regex engines may differ; runtime validation is authoritative. Version strings are declared labels, not verified version outputs.

Example (illustrative pin only; never use as a real trusted digest):

```json
{"schema_version":"1.0","required":["audit"],"providers":[{"id":"audit","version":"1.2.3","path":"/opt/trusted/audit","sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","timeout_ms":30000,"output_bytes":1048576}]}
```

The API accepts bytes, not a path; the caller must bound file reads and authenticate the policy source. Do not use untrusted project manifests as owner policy. No CLI command, automatic provisioning, policy evaluation or provider registration is introduced in this slice.
