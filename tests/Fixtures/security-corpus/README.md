# Security detection corpus

Labeled PHP and configuration cases for `tests/security-scan-real.php`, the real-tool regression of
`kcode security:scan`. The corpus is bounded on purpose: it holds the patterns the providers are
documented to support, their known false alarms and their known blind spots. It is not a benchmark,
and the precision and recall measured on it say nothing about other code.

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
| `vulnerable/src/LeadingBackslash.phps` | 21 | The Semgrep rules on native functions and constants that carry a leading backslash. |
| `vulnerable/src/BreachedPasswords.phps` | 24 | Uses of a fast digest that are not a Pwned Passwords range query, or a query whose digest is used for something else: 19 reported and 2 missed, beside 3 range queries ([ADR-043](../../../docs/adr/ADR-043-pwned-passwords-range-query.md), [ADR-052](../../../docs/adr/ADR-052-scanner-rules-read-the-backslash-and-the-digest.md)). |
| `clean/src/Escaped.phps` | 9 | Safe counterparts of the taint cases: prepared statements, casts, escaping, allow-lists. |
| `clean/src/Sound.phps` | 25 | Safe counterparts of the Semgrep cases. |
| `clean/src/LeadingBackslash.phps` | 14 | Safe uses of native functions and constants that carry a leading backslash. |
| `clean/src/BreachedPasswords.phps` | 5 | The range query itself: a typed and an untyped constant, and other ways to read the answer and to take the password. |

## Configuration files

The configuration cases of a project are one `config.txtar` file: a line `-- <path> --` starts a file,
and the lines up to the next such line are its content. Stored this way, no tool reads them as a
Dockerfile, a workflow or an ini file of this repository. The regression writes each file to its path
in the temporary project.

A label is a comment on a line of its own and describes the line that follows it. Comments start with
`#` in workflows and Dockerfiles and with `;` in ini files:

```dockerfile
# corpus: vulnerable semgrep-config=kcode.config.dockerfile.base-image-untagged-or-latest
FROM php:latest
```

The four outcomes are counted as in the table above. `composer.json` has no comments: the regression
writes it with `config.secure-http` and `config.allow-plugins` set unsafely in the vulnerable project
and safely in the clean one, and labels those two lines itself.

| File in the archive | Labeled lines | Purpose |
|---|---|---|
| `vulnerable/config.txtar`: `.github/workflows/release.yml` | 9 | Untrusted context in three `run` steps, an unpinned action and an unpinned reusable workflow, `write-all` on the workflow and on a job; one false alarm (a comparison expression) and one miss (the `script` input of an action). |
| `vulnerable/config.txtar`: `.github/workflows/triage.yaml`, `preview.yml` | 2 | `pull_request_target` as a mapping and as a list entry, with a checkout of the head commit and of the merge ref. |
| `vulnerable/config.txtar`: `Dockerfile`, `docker/php/Dockerfile.worker`, `build/Containerfile` | 13 | Base images without tag or with `latest` (also with `--platform` and with a registry host), downloads piped into `sh`, `bash` and `php`, a last `USER` that is root; a stage name and a build argument that must not be reported; one miss (an address with `&`). |
| `vulnerable/config.txtar`: `docker/php/php.ini`, `public/.user.ini` | 6 | The three ini rules with `On`, `1`, a quoted value, a trailing comment and `stderr`; one miss (a value taken from the environment). |
| `clean/config.txtar`: `.github/workflows/ci.yml`, `label.yaml` | 8 | Pinned and local actions, a value passed through `env:`, trusted contexts, scoped permissions, a `pull_request_target` workflow that checks out the base. |
| `clean/config.txtar`: `Dockerfile`, `docker/php/worker.dockerfile` | 8 | Tagged and digest-pinned images, a stage reference, `scratch`, a verified download, a download piped into `tar`, a `USER root` that is not the last. |
| `clean/config.txtar`: `docker/php/conf.d/app.ini`, `config/services.ini` | 6 | Safe values, a directive in a comment, and an application ini file with a similar key. |
| `malformed/config.txtar` | none | A workflow that is not YAML, a Dockerfile Semgrep parses in part, a `composer.json` cut short and an ini file with unreadable lines. The regression adds one at a time to the clean project. |

The vulnerable project also holds unsafe Dockerfiles and ini files under `vendor/`, `.kcode/`,
`node_modules/` and `.git/`. They are outside the configuration scope, carry no label, and would fail
the comparison if they were reported.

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
the measured table in [SECURITY-REGRESSION.md](../../../docs/security/SECURITY-REGRESSION.md). A new
kind of configuration file needs a rule that reads it and an entry in the configuration scope
(`src/Security/ConfigurationScope.php`): a file the scope names and no rule reads makes the scan
incomplete.
