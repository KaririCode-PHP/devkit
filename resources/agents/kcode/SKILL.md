---
name: kcode
description: Run and interpret the quality, security, performance and documentation gates of a PHP Composer project with KaririCode Devkit (kcode). Use it to check code style, run PHPStan, Psalm and PHPUnit, audit dependencies, scan for secrets, audit loops for quadratic cost or run the assurance plan, and to read their JSON results and exit codes.
---

# kcode

`kcode` installs PHPUnit, PHPStan, Psalm, PHP-CS-Fixer and Rector into the `.kcode/` directory of a
Composer project and runs them. It executes the project's code, so use it only in a project the user
trusts.

## Before you start

- Run `kcode` from the project root or any directory below it: the project root is the nearest
  directory that holds a `composer.json`.
- `kcode --help --json` lists the commands of the installed version, and which of them accept `--json`.
  A command that is not in that list does not exist in this version.
- The first command in a project may install the toolchain. In JSON mode that output goes to standard
  error, and standard output still holds one JSON document.

## Check the code

Prefer the JSON form. It prints one document on standard output, and the exit code is the same as
without the flag.

| Question | Command |
|---|---|
| Does the development quality pipeline pass? | `kcode quality --json` |
| Do the tests pass? | `kcode test --json`, with `--filter=<name>` or `--suite=<name>` to narrow it |
| Does static analysis pass? | `kcode analyse --json` |
| Is the code style right? | `kcode cs:fix --check --json` |
| What would Rector change? | `kcode rector --json` |

Read `passed` and `exit_code` first. Then read each entry of `tools`: `status` is `passed`, `failed` or
`skipped`; read `output` for the reason, including a missing tool or an inapplicable configuration
check. A skipped control is not a passed control. Fix the code and run the same command again. `kcode quality` exits with 1 when any tool
fails; `analyse` exits with the highest code of PHPStan and Psalm; the single-tool commands exit with
the code of their tool.

This is the development quality pipeline, not release admission. It checks style, PHPStan, Psalm,
declared configuration providers where applicable, and PHPUnit. A passing result does not establish
Specification or ARFA conformance, ASVS, mutation score, performance or an independently
verified release. Report findings, missing evidence and justified inapplicability separately.

## Other gates

- `kcode assure --plan` shows the controls of the project's assurance profile without running them, and
  `kcode assure` runs only the selected profile controls as one decision: exit 0 passed, 1 findings,
  2 incomplete. Verify that the applicable mandatory controls are selected and the evidence belongs
  to the exact candidate. Do not use a fast or partial profile as release admission.
- `kcode security` audits the Composer dependencies, `kcode secret:scan` searches the project for
  credential patterns, `kcode complexity` checks the complexity budgets of `src/`, and
  `kcode perf:audit --json` reports the loops whose cost grows with the square of their array.
- `kcode perf:cachegrind --json` compares the instruction counts of the benchmarks `devkit.php` declares
  with the committed baseline. It needs Valgrind and runs for minutes; `--update-baseline` rewrites the
  baseline, so run it only when the user asks.
- `kcode docs:lint` checks the Markdown structure and local links of the documentation and prints JSON.
- `kcode docs:examples:run --json` runs the PHP examples of the README, of `docs/` and of the docblocks,
  each in a fresh process: exit 0 passed, 1 failed, 2 incomplete. A failure names the file and line of the
  example. Mark a fragment that cannot run with a first line `// illustrative`.
- `kcode spec:check --json` checks the declarations of `composer.json` and the configuration committed at
  the root against the KaririCode Specification that kcode bundles: exit 0 passed, 1 failed, 2 incomplete.

## Through MCP

When your client is connected to `kcode mcp`, the same checks are tools: `quality`, `test`, `analyse`,
`cs_check`, `rector_preview`, `perf_audit`, `assure_plan`, `assure` and others. Each result carries `exit_code`,
`passed`, `output` and, for the commands that print one, the JSON `report` described above.

## Ask the user first

These commands change the project or its environment. Run them only when the user asks for it:

- `kcode cs:fix` without `--check`, `kcode rector --fix` and `kcode format` rewrite source files.
- `kcode migrate`, `kcode init --config` and `kcode clean --all` change or remove project files.
- `kcode up`, `kcode down`, `kcode exec` and `kcode shell` start, stop or enter the project container.
- `kcode security:image` and `kcode security:dast` scan an image or attack a running application, and
  need owner documents pinned by their SHA-256, such as the authorization of the target.
