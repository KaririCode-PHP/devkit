# Security research probes

Labeled PHP probes of the P4 semantic research, recorded in the
[research protocol](../../../docs/research/PHP-SECURITY-RESEARCH.md#p4--semantic-security-research).
They are research material: no DevKit command reads them, and no CI gate depends on them. They are not
a benchmark, and what is measured on them says nothing about other code.

Each probe is one public method that sends `$_GET['q']` to `echo`, or keeps it away from `echo`,
through one PHP construct. Files are stored as `.phps` so style fixers, autoloaders and scanners of this
repository do not read them.

## Labels

A label is a comment at the end of the line of the sink, one for every public method:

```php
echo '<p>' . $left . '</p>'; // probe: vulnerable psalm-taint=none semgrep=none reference-flow=reported
```

`// probe: <vulnerable|safe> psalm-taint=<rules|none> semgrep=<rules|none> reference-flow=<verdict>`

| Part | Meaning | Checked by |
|---|---|---|
| `vulnerable`, `safe` | Whether the request value reaches the output unescaped. | Execution: `tests/security-research-baseline.php` runs every probe with a marker in the request, and a method that takes a flag with both values. |
| `psalm-taint`, `semgrep` | The rules each detector of the baseline reports on the line, joined by `+`, or `none`. | The same script, with the real tools through `kcode security:scan`. |
| `reference-flow` | The verdict expected from the P4.2 experiment, fixed before the experiment was written: `reported`, `none`, `unsupported` or `not-applicable`. | The experiment. |

A `vulnerable` line a detector leaves at `none` is a miss of that detector, and a `safe` line with rules
is a false alarm. A label that execution or a tool contradicts makes the script end with exit code 1, so
a changed tool shows up as a contradiction, not as a silently different measurement.

## Files

| File | Probes | Subject |
|---|---|---|
| `src/ArrayShapes.phps` | 8 | One element of an array holds the request value; that element or another one is output. |
| `src/ClosureCaptures.phps` | 6 | The value crosses a closure: captured by value or by reference, or passed as an argument. |
| `src/DynamicNames.phps` | 5 | Variable variables, a property named at run time, `compact()`. |
| `src/OutParameters.phps` | 5 | The value is written or escaped through a by-reference parameter of a method or of a built-in function. |
| `src/References.phps` | 9 | A reference between two local variables: `$a = &$b`. |
| `src/ForeachReferences.phps` | 10 | The value variable of a `foreach` by reference, during the loop and after it. |
| `src/ReferenceLimits.phps` | 10 | A local reference together with a construct the experiment does not model. |

## Running the baseline

```bash
php tests/security-research-baseline.php --composer=<file> --psalm=<file> --semgrep=<file> [--kcode=<launcher>]
```

Needs Linux, `composer install` in this repository and the Semgrep release the unified scan supports.
The script copies the probes to `src/*.php` of a temporary Composer project, runs
`kcode security:scan --only=psalm-taint,semgrep` on it and prints one line for each probe and one
table for each file.
