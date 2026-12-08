# Security detection corpus

Labeled PHP cases for `tests/security-scan-real.php`, the real-tool regression of `kcode security:scan`.
The corpus is bounded on purpose: it holds the patterns the providers are documented to support, their
known false alarms and their known blind spots. It is not a benchmark, and the precision and recall
measured on it say nothing about other code.

Files are stored as `.phps` so style fixers, autoloaders and scanners of this repository do not read
them. The regression copies them to `src/*.php` in a temporary project, together with the
[reference locks](../composer-audit/README.md). Nothing here is executed.

## Labels

A label is a comment at the end of the line a tool reports:

```php
$pdo->query("SELECT * FROM users WHERE id = " . $_GET['id']); // corpus: vulnerable psalm-taint=TaintedSql semgrep=kcode.php.sql-built-by-concatenation
```

`// corpus: <vulnerable|safe> <detector>=<rule>[+<rule>…]|none …`

| Line | Detector expectation | Counted as |
|---|---|---|
| `vulnerable` | one or more rules | true positive: the detector must report exactly these rules on this line |
| `vulnerable` | `none` | false negative: a real weakness the detector is known to miss |
| `safe` | one or more rules | false positive: safe code the detector is known to report |
| `safe` | `none` | true negative: the detector must stay silent |

A detector that is not named on a line has no expectation there, but the regression still fails if it
reports that line: every reported line must carry a label for the reporting detector. A changed tool or
rule therefore shows up as a failed check, not as a silently different measurement.

## Files

| File | Labeled lines | Purpose |
|---|---|---|
| `vulnerable/src/Taint.phps` | 21 | Request data reaching SQL, HTML, shell, include, header, unserialize, file, eval, SSRF, callable, cookie, XPath and `extract` sinks: flows Psalm reports. |
| `vulnerable/src/Unsupported.phps` | 7 | Vulnerable flows Psalm does not report: `$_SERVER`, `php://input`, stored data, an un-annotated request object, a closure argument, `mail()` headers and a flow masked by a shorter flow into the same sink. |
| `vulnerable/src/FalseAlarms.phps` | 6 | Safe code that Psalm or Semgrep reports: validated or encoded values, a column allow-list and a digest that is not a password hash. |
| `vulnerable/src/Patterns.phps` | 33 | The eight Semgrep rules: 28 reported cases and 5 variants the rules miss. |
| `clean/src/Escaped.phps` | 9 | Safe counterparts of the taint cases: prepared statements, casts, escaping, allow-lists. |
| `clean/src/Sound.phps` | 25 | Safe counterparts of the Semgrep cases. |

## Secrets and dependencies

Secret-shaped values are not stored in this repository. The regression derives them at run time from
fixed seeds with SHA-256, so they are deterministic, nonfunctional and have the shape and entropy of
the real formats. It writes them into the temporary project:

| Planted in the vulnerable project | Expected |
|---|---|
| AWS access key, GitHub token, high-entropy database password, RSA private key block | reported |
| GitHub token on a line that ends with `gitleaks:allow` | reported: the comment is not honoured |
| Low-entropy password, token split across two string literals | not reported: known blind spots |
| Tokens under `vendor/`, `.kcode/`, `node_modules/` and `.git/` | not reported: outside the scan scope |

The clean project holds lookalikes that must not be reported: an environment reference, a placeholder,
the access key of the AWS documentation, a SHA-256 checksum, a UUID and a public key block.

Dependency cases come from the reference locks: the `mixed` lock as the project lock and the
`vulnerable` lock as the toolchain lock of the vulnerable project, and the `clean` lock for both in the
clean project.

## Changing the corpus

Add a case only for a pattern a provider is documented to support, a false alarm or a blind spot worth
recording. Give the line a label for every detector that reports it, run the regression, and update
the measured table in [SECURITY-REGRESSION.md](../../../docs/security/SECURITY-REGRESSION.md).
