# ADR-025: kcode runs the PHP examples of the documentation

**Status:** Accepted
**Date:** 2026-12-11

## Context

`docs:examples` indexes the PHP fences of the documentation and `docs:examples:verify` checks their
tokenizer syntax. Neither runs an example, so an example that calls a method that does not exist, passes
the wrong arguments or prints another result than its text says passes both. KaririCode Specification
4.5.0 (§17.3, release candidate) asks for more: every PHP example of `README.md`, of `docs/**/*.md` and of
a fenced `php` block of a docblock runs in a fresh process, after the Composer autoloader and the
project's `tests/Documentation/prelude.php` when it has one, with assertions on, and passes when it exits
0. An example that opens with `// illustrative` is a sketch and is not run; decision records are exempt,
because an accepted record keeps the code of its decision and is not edited.

One component already works this way: `kariricode/processor-pipeline` runs the 98 `php` blocks of its
docblocks through `tests/Documentation/DocblockExamplesTest.php`, after a prelude, with assertions on. The
other nineteen would each need their own test.

The `docs:*` commands read a project and never run its code, a boundary SPEC-004 states. Running an
example runs that code, as `kcode test` runs the project's tests.

## Decision

- `kcode docs:examples:run` runs the examples §17.3 names. `DocumentationExampleCollection` finds them:
  the `php` fences (the first word of the info string) of `README.md`, `README.pt-br.md` and the Markdown
  under `docs/` other than the decision records, and the `php` fences inside the docblocks of `src/`, read
  with PHP's tokenizer. Nothing is executed while they are collected.
- `DocumentationExampleRun` writes each example to its own file and runs it with `php -d
  zend.assertions=1 -d assert.exception=1` and an `auto_prepend_file` that turns every notice, warning and
  deprecation into an `ErrorException`, then loads `vendor/autoload.php` and the prelude. The prelude is
  prepended, not concatenated, so an example keeps its own `<?php`, `declare` and `namespace` lines; one
  without `<?php` gets `<?php` and, unless it declares them, strict types, as KaririCode code has.
- Each example has a time limit, 30 seconds by default and 1 to 300 with `--timeout`. `ProcessExecutor`
  gains the limit for every caller: a process still running when it passes is killed and its result is
  `timedOut`, with exit code 124 and the output written before.
- Messages point at the documentation: the path and the lines of the program are replaced by the source
  and the lines of the example, so `README.md:42` is the line to change.
- The verdict follows §26 and the security gate: passed (exit 0), failed (exit 1, an example failed or ran
  out of time) or incomplete (exit 2, no autoloader, no writable directory, or a PHP that cannot start). A
  skipped sketch counts in no direction. `--json` prints one document.
- The command prepares the container, not the toolchain: in Docker mode the examples run in the project
  container, with the programs under `.kcode/build/`, which the container sees at the same path; on the
  host they run with the PHP that runs kcode, in a directory under the system's temporary directory. The
  directory is removed after the run.
- `kcode mcp` serves the command as the tool `docs_examples`, annotated as running the project's code, as
  `test` is.

## Consequences

- An example in the documentation becomes a test that every component can run without writing one, and
  the portal can show examples that ran.
- `docs:examples:run` is the one `docs:*` command that runs the project's code; SPEC-004's boundary holds
  for the others. It is not part of `docs:quality`, which stays a read-only gate.
- Examples run in the project's environment: the autoloader of `vendor/`, the extensions of its PHP, its
  database if an example opens one. An example that needs a service it cannot reach fails; the remedy is a
  fixture in the prelude, or the `// illustrative` marker.
- The time limit kills the direct child. In Docker mode that is the `docker compose exec` client, and what
  it started in the container ends on its own; on the host, a process the example started itself is not
  followed.
- The examples of the components fail until they are written to run: on the twenty components, 6 of the
  248 PHP examples of the READMEs and `docs/` are complete programs (proof checklist E15 of the
  specification). Their adoption is the work §33 of the specification lists, not a property of this tool.
- The Devkit gates its own examples: CI runs `kcode docs:examples:run` after the documentation lint, and the
  17 interface listings of its specifications that are excerpts, not programs, carry the
  `// illustrative` marker. The other 9 run.
