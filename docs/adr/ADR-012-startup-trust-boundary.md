# ADR-012: Explicit startup trust boundary

Status: Proposed; implementation candidate. Date: 2026-12-08.

## Context

The CLI loads a Composer autoloader and eagerly detects project context before command dispatch. Project detection executes devkit.php. Even commands that do not require provisioning may therefore execute checkout-controlled PHP. Merely disabling provisioning is insufficient.

## Decision

Introduce an explicit refusal mode at the trusted launcher entrypoint, before Composer autoload, project discovery, configuration and runner registration. Select it with --untrusted before the literal option terminator or KCODE_UNTRUSTED=1. Either opt-in is sufficient; no CLI opt-out. Invalid environment values fail closed. In this first slice only exact security:doctor is admitted; it reports mode and explicitly reports that no security checks ran. All other invocations in untrusted mode are refused with exit 2. Legacy mode remains the default for compatibility.

The guard is directly loaded from the trusted launcher package, not the target checkout. It has no project or Composer dependencies. A trusted independent PHAR or trusted installation and trusted PHP runtime are prerequisites; a launcher, PHP ini, auto_prepend_file or shell controlled by the target is outside this boundary.

## Consequences

No claim of sandboxing, automatic trust detection, safe scanning or full P0 completion. Future declarative-only operations require separate review of path containment, resource bounds and parser safety before allowlisting. Programmatic callers of internal classes are outside this CLI admission contract. No silent weakening by project configuration. Docker is not an alternative to the startup boundary.
