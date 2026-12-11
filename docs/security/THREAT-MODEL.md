# Threat model

[Handbook](../README.md) · [Security architecture](SECURITY-ARCHITECTURE.md) · [Security policy](../../SECURITY.md)

Status: initial model, not reviewed independently — 2026-12-08. The AI agent
and the boundary MCP client → CLI were added on 2026-12-11 for `kcode mcp`,
which 1.5.0 introduced.

The model is informed by STRIDE and was drawn at commit
`58558ac2cb517f145892a4e4c85388c4554c2089`. Its assets are the source,
credentials, policy, dependency graphs, the toolchain, evidence and the PHAR
releases. Its actors are the developer, the CI runner, the maintainer, an
external provider, an AI agent connected through `kcode mcp` and an untrusted
contributor. The threats are hypotheses drawn from the trust boundaries, not
confirmed exploits.

| Boundary | Threat | Mitigation and evidence |
|---|---|---|
| Checkout → CLI | Executable `devkit.php`, autoloader, plugin, root config | An explicit trust decision before project code runs; a sentinel test of the untrusted mode |
| CLI → executable | Substitution through `PATH` or `vendor/` | Security providers pinned by path and SHA-256; adversarial stub tests |
| CLI → process | Hung process, oversized output, inherited credentials | Deadlines, output limits and an environment allowlist; timeout and flood fixtures |
| CLI → filesystem | Symlink escape, path injection, evidence overwrite | Root containment, safe paths and private temporary directories; traversal and link fixtures |
| Host → Docker | Writable mount, privilege or socket access | The security commands use no container engine; the quality container mode is not a sandbox |
| Scanner → network | Disclosure, stale or unavailable advisories | An unavailable advisory source makes the scan incomplete, never passed; network access itself is not restricted |
| Scanner → report | Malicious output, leaked secret, forged diagnostic | Bounded parsing, secret findings without their value, escaped paths and schema verification |
| Policy → gate | Silent skips, suppressions, false approval | Explicit execution states, fail closed for required controls, and no suppression mechanism |
| MCP client → CLI | An AI agent changes the project, runs an arbitrary program or passes an argument a command does not take | A fixed catalog with no command that changes source files or runs an arbitrary program, an unknown tool or argument refused, and the server refused in untrusted mode; catalog and launcher tests. A tool of the catalog still runs the project's code, as `kcode test` does |
| CI → release | Mutable Actions, overbroad token, artifact replacement | Pinned actions, least privilege, the exact revision and verification of the artifact attestation |
| Portal → consumer | Disclosure of proprietary evidence | Explicit publication admission, minimal projection and no automatic upload |

The container mode is not a sandbox, and the project's PHP configuration and
tools run as trusted code. Use the startup refusal mode only with a trusted,
independent launcher and PHP runtime; it performs no scan. Do not run ordinary
`kcode` commands on an untrusted repository with credentials or privileged
access. Devkit provides no sandbox and never infers trust on its own. A scan
result is not proof that a weakness is absent.

## Residual risks

- Bounded execution limits the captured output, terminates the direct child
  on timeout and passes an explicit environment. Descendant processes,
  filesystem and network access, total memory and CPU, and trust in the
  provider remain open: do not use it as a sandbox.
- Pinned provider admission rejects mismatched bytes and an unsafe path or
  file mode before execution. It presumes a trusted source for the digest and
  a protected installation. Directory permissions, the provider's own
  dependencies and the race between verification and execution remain open,
  and the publisher is not authenticated.
- CI pins its actions, keeps no checkout credentials, uses read-only tokens by
  default and separates the release jobs; the publisher compares the
  candidate's digests and rechecks the exact `main` gates. Upstream runtime
  dependencies, repository permissions, branch rules, release race windows and
  trust in the maintainers remain open. See
  [SPEC-012](../spec/SPEC-012-ci-security-hardening.md).
