# AI agents

[Handbook](README.md) · [CLI](CLI.md#json-output-unreleased) · [ADR-020](adr/ADR-020-agent-integration.md)

An AI agent can use `kcode` in three ways, and each one works without the others. All of them are
unreleased: they exist only on the `main` branch.

| Way | For | What it gives the agent |
|---|---|---|
| JSON output | An agent with a shell, such as Claude Code, Codex, Gemini CLI or Cursor | One JSON document per command instead of human output |
| Agent Skill | An agent that loads skills | Which command answers which question, how to read the result and what not to run |
| MCP server | An MCP client, with or without a shell | The same commands as typed tools (see below) |

`kcode` executes the project's code in every case, so an agent should use it only in a project the user
trusts.

## JSON output

`kcode --help --json` lists the commands of the installed version, and `quality`, `test`, `analyse`,
`cs:fix` and `rector` print a JSON report with `--json`. The [CLI reference](CLI.md#json-output-unreleased)
describes both documents.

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

## Contributing to Devkit with an agent

The repository's own [AGENTS.md](../AGENTS.md) tells a coding agent how to set up the project, which
gates to run before it proposes a change, and the rules of the repository.
