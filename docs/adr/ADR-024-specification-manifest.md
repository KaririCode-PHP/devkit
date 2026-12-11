# ADR-024: kcode reads the KaririCode Specification from its manifest

**Status:** Accepted — amended by [ADR-026](ADR-026-devkit-meets-the-specification-gate.md): the gate of kcode itself is the configuration committed at its root, not the generated one
**Date:** 2026-12-11

## Context

kcode applies rules of the KaririCode Specification, and wrote them down itself. The complexity budgets of
§13 were constants of `resources/quality/complexity.php`, under a comment that named V4.3.3, and other
comments of `src/` and of the bundled scripts cited that version. A new version of the specification meant
finding every copy by hand, and nothing showed which version a build of kcode applied.

The specification repository (`KaririCode-PHP/specification`) now generates `manifest.json` from its own
text, with `tools/manifest.py`, and its CI fails when the committed manifest differs from the text. The
manifest holds the version and status of the specification and of ARFA, the SHA-256 of every document,
and the rules a tool can check: the complexity budgets and how they are counted, the quality gate of
§29.1, the security verdicts and their exit statuses, and the declarations of §4.

§4 asks a component to declare its ARFA and ASVS levels in `extra.kariricode` of `composer.json`, and gate
G4 requires both. §29.1 asks for the configuration committed at the root: PHPStan at `level: max` with no
baseline, Psalm at `errorLevel="1"` with no baseline, PHP-CS-Fixer with `@PER-CS3x0`, and PHPUnit with
`failOnRisky`, `failOnWarning`, `failOnNotice` and `failOnDeprecation`. No command checked either.

## Decision

- kcode bundles the manifest byte for byte in `resources/specification/manifest.json`, with
  `resources/specification/pin.json`, which names the repository, the commit and the SHA-256 of the
  manifest. `Specification` reads both, refuses a manifest that differs from its pin, and refuses one that
  lacks a rule kcode reads. The PHAR bundles both files.
- `kcode complexity` hands the verified manifest to `complexity.php` as its first argument. The script
  reads its budgets from `rules.complexity`, refuses a manifest that counts in another way than it does
  (a `match` counted once, the Parameter Object constructor exempt, the public methods a soft budget), and
  refuses to run without one. Its summary names the version of the specification.
- `kcode spec:check` checks a project against the bundled specification. It reads the declarations of
  `composer.json` and the configuration committed at the root, runs no tool and writes no file. Its
  verdict is passed, failed or incomplete, with the exit status the manifest gives each, as for the
  security gate; a warning, such as a `spec` older than the bundled version or a rule-set name the
  specification accepts in place of the current one, does not fail. `--json` prints one document.
- Comments of the source and of the scripts cite the specification by section only. The manifest says
  which version a build applies.
- The configurations each tool reads at the root are named once, in `RootConfigs`, for the runners and for
  `spec:check`.
- A move to another version of the specification is a change of the two bundled files, reviewed like any
  other change: the pin is taken from the release of the specification repository, and the tests read the
  bundled manifest instead of repeating its values.

## Consequences

- A build of kcode applies one version of the specification, which `spec:check` prints with the commit it
  came from. A component verified against another version gets a warning, not a failure.
- The generated configurations of `kcode init` are unchanged: the `kariricode` profile still generates
  PHPStan level 9 and Psalm level 3, which is the gate of kcode itself. §29.1 asks for the configuration
  committed at the root, and `spec:check` checks that one; a project that runs the generated
  configuration fails its `root_configs` check.
- `spec:check` reads files without running them. A level that only a file included by `phpstan.neon` sets
  is not seen, and the check is then incomplete instead of a guess.
- With `--json`, `Application` sends the output of attached processes to standard error only for a command
  that prepares a toolchain or a container. `spec:check` prepares neither, so an unreadable project reaches
  the command, which reports it as incomplete.

## References

- [ADR-009](ADR-009-root-config-precedence.md): the configuration committed at the root, and `root_configs`.
- [ADR-021](ADR-021-devkit-gates-itself.md): the gates kcode runs on itself.
- [CLI reference](../CLI.md#specification-conformance): `kcode spec:check`.
- [Evidence](../EVIDENCE.md): `kcode complexity`.
- KaririCode Specification §4, §13, §24.1 and §29.1; `manifest.json` and `tools/manifest.py` of
  `KaririCode-PHP/specification`.
