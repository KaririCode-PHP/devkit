# AI agents

[Handbook](README.md) · [CLI](CLI.md#json-output) · [ADR-020](adr/ADR-020-agent-integration.md)

For a separate, opt-in test of onboarding and the first project change, see [Adoption review](ADOPTION-REVIEW.md) (since 1.9.0).

An AI agent can use `kcode` in three ways, and each one works without the others. All of them exist
since 1.5.0.

| Way | For | What it gives the agent |
|---|---|---|
| JSON output | An agent with a shell, such as Claude Code, Codex, Gemini CLI or Cursor | One JSON document per command instead of human output |
| Agent Skill | An agent that loads skills | Which command answers which question, how to read the result and what not to run |
| MCP server | An MCP client, with or without a shell | The safe commands as typed tools, with structured results |

`kcode` executes the project's code in every case, so an agent should use it only in a project the user
trusts.

## JSON output

`kcode --help --json` lists the commands of the installed version, and `quality`, `test`, `analyse`,
`cs:fix` and `rector` print a JSON report with `--json`. The [CLI reference](CLI.md#json-output)
describes both documents.

The quality pipeline reports its own controls, not release admission. A skipped
control is not a pass, and a successful assurance profile establishes only the
controls that its plan selected. Verify each applicable mandatory gate and
candidate-bound evidence before making a conformance or admission claim.

## Agent Skill

`kcode agent:skill` prints a skill in the format of the
[Agent Skills specification](https://agentskills.io/specification):
a `SKILL.md` file with a name, a description that tells the agent when to load it, and instructions.
`kcode` writes no file; save the output in the skills directory of the tool, for example:

```bash
mkdir -p .claude/skills/kcode
kcode agent:skill > .claude/skills/kcode/SKILL.md
```

The skill tells the agent to prefer the JSON output, how to read `passed`, `status` and `output`, and to
ask the user before it runs a command that rewrites files, starts containers or scans an application.
Review the file before you commit it, as you would any instruction you give an agent.

## MCP server

`kcode mcp` serves the Model Context Protocol on standard input and output, the stdio transport. An MCP
client starts it as a subprocess in the project directory and closes its standard input to stop it; it
opens no network port. It implements the stateless revision 2026-07-28 and answers the `initialize`
handshake of 2025-11-25, 2025-06-18 and 2025-03-26 clients.

The metadata of each request decides which of the two answers it. In the stateless revision every request,
`server/discover` included, carries the protocol version and the client capabilities in `params._meta`.
Without them, or with a value of another type, the answer is `-32602`; `ping`, which that revision removed,
is an unknown method. An error about a message whose `id` cannot be read has no `id`, except after an
`initialize`, when it is the `null` of JSON-RPC 2.0.

Most clients take the command in their configuration file. For example, a project-level `.mcp.json`:

```json
{
  "mcpServers": {
    "kcode": {
      "command": "kcode",
      "args": ["mcp"]
    }
  }
}
```

With Claude Code the same is `claude mcp add kcode -- kcode mcp`. Add `--docker` before `mcp` to run the
tools in the project container. The server serves the project of the directory it starts in; start it
from the project, or set the working directory in the client configuration.

| Tool | Command it runs |
|---|---|
| `quality` | `kcode quality --json` |
| `test` | `kcode test --json`, with the optional arguments `filter` and `suite` |
| `analyse` | `kcode analyse --json` |
| `cs_check` | `kcode cs:fix --check --json` |
| `rector_preview` | `kcode rector --json` |
| `assure_plan` | `kcode assure --plan`, with the optional argument `profile` (`fast` or `standard`) |
| `assure` | `kcode assure`, with the optional argument `profile` |
| `dependency_audit` | `kcode security` |
| `secret_scan` | `kcode secret:scan` |
| `complexity` | `kcode complexity` |
| `perf_audit` | `kcode perf:audit --json` |
| `docs_lint`, `docs_verify`, `docs_references`, `docs_architecture` | `kcode docs:lint`, `docs:verify`, `docs:references`, `docs:architecture` |
| `docs_examples` | `kcode docs:examples:run --json` |
| `commands` | `kcode --help --json` |

Each call runs its command as a child of the same launcher and returns `exit_code`, `passed`, `output`
and `truncated` as structured content, and `report`, the JSON document, for the commands that print one.
The output keeps its last 64 KiB, and a report larger than 512 KiB is left out. A command that finds
problems is a successful call whose `passed` is `false`; an argument the tool does not accept is a tool
error. Each tool declares MCP annotations: no tool is destructive, `quality`, `test` and `assure` run
the project's tests, `docs_examples` runs the examples of its documentation, and `dependency_audit`
and `assure` reach the advisory sources of Composer.

No tool changes source files, runs an arbitrary program, starts or stops containers, or scans an image
or an application: `cs:fix`, `rector --fix`, `format`, `migrate`, `init`, `clean`, `run`, `exec`,
`shell`, `up`, `down`, `security:image`, `security:dast` and `perf:cachegrind`, which runs Valgrind for minutes and rewrites its baseline on request, stay in the CLI, for the user to run.

Limits:

- The server runs the project's code like any other command: connect it only to a project the user
  trusts. The untrusted startup mode refuses `kcode mcp`.
- A long run, such as the tests of a large project, can exceed the timeout of a client; the server does
  not report progress while a command runs.
- MCP annotations are hints for the client, not enforcement.
- The server offers the tools of MCP and none of its other features, and does not claim full conformance with
  the revision 2026-07-28. One limit is known: a message that repeats a name is read with its last value, as
  `json_decode()` does, so a request with two `id` members is answered under the last one. `kariricode/mcp`
  refuses such a message, without an `id`.

## Contributing to Devkit with an agent

The repository's own [AGENTS.md](../AGENTS.md) tells a coding agent how to set up the project, which
gates to run before it proposes a change, and the rules of the repository.
