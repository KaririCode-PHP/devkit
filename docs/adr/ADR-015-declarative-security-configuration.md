# ADR-015: Declarative security configuration

Status: Proposed; parser implementation candidate. Date: 2026-12-08.

Owner-approved configuration must be data, not executable PHP. Introduce a separate immutable JSON configuration model with strict field and type validation, bounded bytes and nesting, duplicate decoded-key rejection, unique provider identifiers and explicit required-provider references. Normalize list ordering for stable inspection. No implicit lookup in the target checkout, no environment interpolation, no merging and no policy weakening overrides. The trusted caller supplies bytes; this parser does not establish their origin.

A provider record binds the approved identifier, declared version, absolute lexical executable path, SHA-256 pin and bounded execution budgets. The declaration is not proof of installation, version or publisher authenticity. Canonical filesystem identity and integrity are checked at admission, not parsing.

Existing devkit.php remains the trusted legacy configuration. New model is not wired to CLI or provisioner yet. Future owner-policy loading must authenticate source and enforce precedence before any project-controlled inputs are read. Unknown fields and schema versions fail closed. No claim of a complete policy engine. See [SPEC-008](../spec/SPEC-008-security-configuration.md).
