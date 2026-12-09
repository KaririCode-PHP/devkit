# ADR-015: Declarative security configuration

**Status:** Accepted
**Date:** 2026-12-08

## Context

`devkit.php`, the configuration of KaririCode Devkit, is PHP code that the project supplies and the launcher executes ([ADR-012](ADR-012-startup-trust-boundary.md)). The security providers need a configuration that an owner approves and pins: which providers are required, which executable each one is and the limits of its execution. Executable code in the checkout cannot play that role, because the project under scan could change it.

## Decision

Owner-approved security configuration is data, not executable PHP. It is a separate, immutable JSON model, `Security\SecurityConfiguration`.

- Fields and types are validated strictly. An unknown field or an unknown schema version is rejected.
- The document is bounded in bytes and in nesting depth, and a property name that occurs twice after decoding is rejected.
- Provider identifiers are unique, and every required provider refers explicitly to a declared provider.
- The order of the lists is normalized, so that the same configuration always reads the same.
- Nothing is looked up implicitly in the target checkout, no environment variable is interpolated, no documents are merged and no override can weaken the policy.

A provider record binds the approved identifier, the declared version, the absolute lexical path of the executable, its SHA-256 pin and the bounded budgets of its execution.

The trusted caller supplies the bytes; the parser does not establish where they came from. `devkit.php` remains the trusted configuration of the earlier commands.

## Consequences

- A declaration does not prove that a tool is installed, which version it is or who published it. The canonical identity of the file and its integrity are checked at admission ([ADR-014](ADR-014-pinned-provider-admission.md)), not when the document is parsed.
- The model is used from the command line, by commands that are all unreleased. `kcode security:scan`, `kcode security:release` and `kcode assure` read an owner document together with its SHA-256, which `Security\TrustedPolicyLoader` checks before anything is parsed. `kcode security:sca`, `kcode security:image` and `kcode security:dast` build a configuration with one provider from their own options, through the same model.
- The digest check shows that the bytes are the ones the caller expected. It does not authenticate their source: the caller has to obtain the digest through an independent channel. With no merging, there is no precedence between documents to enforce.
- Owner documents are not loaded before project-controlled input is read. In the default mode the launcher executes `devkit.php` at startup, before a command loads an owner document, so these commands are for trusted projects only; the untrusted mode refuses them ([ADR-012](ADR-012-startup-trust-boundary.md)).
- The model is not connected to toolchain provisioning, and no provisioning of providers exists.
- The model is one input of the policy decision, not a complete policy engine. The severity threshold and its evaluation are a separate contract ([ADR-017](ADR-017-fail-closed-security-policy.md)).

## References

- [SPEC-008](../spec/SPEC-008-security-configuration.md): the contract of the model and its acceptance cases.
- [JSON Schema of the configuration](../schema/security-configuration-1.0.schema.json): the structure of the document.
- [SPEC-014](../spec/SPEC-014-security-orchestration.md): how owner documents are loaded and checked against their digests.
- [Unified security scan](../security/SECURITY-SCAN.md): how an owner writes and pins the documents.
