# ADR-013: Bounded provider execution

Status: Proposed; initial implementation candidate. Date: 2026-12-08.

## Context

The legacy ProcessExecutor supports existing interactive and tool workflows. Security providers need an explicit operational result, bounded capture and controlled environment. Changing legacy behavior globally could break consumers.

## Decision

Add a separate zero-dependency, Linux-host-only Security/BoundedExecutor for future independently trusted provider adapters. Execute an absolute executable and argument vector, without an intermediate shell; accept an explicitly supplied child environment, never implicitly inherit the caller's environment. Close stdin and drain stdout/stderr concurrently. Use a monotonic deadline and combined output-byte budget, and discard partial output on operational failure. Preserve completed exit codes without interpreting them as security findings or approval.

## Consequences

This is an execution primitive, not a provider, policy decision or sandbox. No existing command uses it yet. Absolute paths do not authenticate executable provenance. Caller must verify the executable and select safe environment values. Completed output remains untrusted and may contain secrets; never log or publish it before provider-specific parsing and redaction. Direct-child termination does not contain descendants. OS-level CPU/memory quotas, process-tree cleanup, external cancellation, container execution and other operating systems remain open. Process creation and kernel cleanup can exceed a requested deadline. No hard real-time or total resource guarantee is claimed.

See [SPEC-006](../spec/SPEC-006-bounded-provider-execution.md).
