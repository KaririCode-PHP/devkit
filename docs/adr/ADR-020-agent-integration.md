# ADR-020: Agent integration through the CLI, agent instructions and an MCP server

**Status:** Accepted
**Date:** 2026-12-09

## Context

Coding agents such as Claude Code, Codex, Gemini CLI, Cursor and Copilot run `kcode` through a shell.
Chat applications and IDE agents reach tools through the Model Context Protocol (MCP), which the
Agentic AI Foundation governs since December 2025; its revision 2026-07-28 made the protocol
stateless. Up to release 1.4.0, KaririCode Devkit serves people only: the quality commands repeat the
human output of each tool, the command list exists only as help text, nothing tells an agent which
command to run and how to read its result, and an MCP client without a shell cannot reach `kcode` at
all.

Exposing every command to an agent is not acceptable. Some commands change the project (`migrate`,
`format`, `cs:fix` without `--check`, `rector --fix`, `clean`, `init`), some run an arbitrary program
(`run`, `exec`, `shell`), and `security:dast` attacks an application.

## Decision

Devkit offers three layers, each usable without the others.

1. **A machine-readable CLI.** `kcode --help --json` lists the global options and every command, with
   whether it prepares the toolchain or the container and whether it supports `--json`. `quality`,
   `test`, `analyse`, `cs:fix` and `rector` accept `--json` and print one versioned JSON document: for
   each tool, its status, exit code, duration and output without terminal colour codes. Standard output
   then carries the document only; the launcher sends its own messages and the output of provisioning
   to standard error. The exit codes do not change.
2. **Agent instructions.** `kcode agent:skill` prints an Agent Skill, a `SKILL.md` file in the format of
   the Agent Skills specification, that an agent loads on demand: which command answers which question,
   how to read results and exit codes, and which commands an agent must not run without the user.
   Devkit never writes it into a project; the person or the agent saves it where their tool reads
   skills. The repository itself gives agents that change Devkit an `AGENTS.md`.
3. **An MCP server.** `kcode mcp` serves MCP over stdio, its only transport, with no network listener.
   It implements the 2026-07-28 revision and answers the `initialize` handshake of older clients, up
   to revision 2025-11-25. Each
   tool runs one existing `kcode` command as a child of the same launcher, as `kcode assure` does, and
   returns its exit code and bounded output. The tools are a curated subset: no command that changes
   the project, runs an arbitrary program or attacks an application is exposed, and every tool carries
   the MCP annotations that describe its effects.

No dependency is added, and the untrusted startup mode refuses `kcode mcp` as it refuses every other
command ([ADR-012](ADR-012-startup-trust-boundary.md)).

## Consequences

- An agent with a shell parses one JSON document per command instead of human output, and an MCP client
  without a shell reaches the same commands.
- The JSON documents and the MCP tool list become contracts: changing them needs a new schema version or
  a reviewed change.
- `kcode mcp` executes the project like every other command, so it is for trusted projects only. MCP
  annotations are hints to the client, not enforcement.
- MCP keeps evolving. Following its revisions is maintenance work, and serving two revisions doubles the
  lifecycle paths to test.
- A long tool run can exceed the timeout of an MCP client; the server does not stream progress.
- The commands the MCP server leaves out stay available through the CLI, under the control of the person
  or the agent with a shell.

## References

- [CLI reference](../CLI.md): the JSON output of the command list and of the quality commands.
- [ADR-012](ADR-012-startup-trust-boundary.md): the startup trust boundary that also covers `kcode mcp`.
- [MCP specification, revision 2026-07-28](https://modelcontextprotocol.io/specification/2026-07-28/changelog)
  and [revision 2025-11-25](https://modelcontextprotocol.io/specification/2025-11-25/basic/lifecycle).
