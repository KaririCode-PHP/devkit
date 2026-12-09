# Troubleshooting

[Handbook](README.md) · [CLI](CLI.md)

```bash
php -v
composer --version
kcode --version
kcode --help
git status --short
```

Capture the exact command, exit status, PHP/tool versions, runtime mode and revision.

| Symptom | Next action |
|---|---|
| Project not detected | Check nearest composer.json and working directory. |
| Binary missing | Check .kcode/vendor/bin, devkit.php tools and kcode init output. |
| CI tool version differs | Compare devkit.lock, PHP/extensions, PHAR digest and generated manifest. |
| Wrong configuration | Check root_configs and generated/root files. |
| PHPStan missing exclusion path | v1.2.2 makes default exclusion optional; inspect custom exclusions. |
| No coverage | Check PCOV/Xdebug coverage support and actual report production. |
| Docker unavailable | Check Compose v2, daemon access and bind mount; use host mode if appropriate. |
| PHAR permission failure | Verify digest and permissions or invoke php kcode.phar. |
| Evidence unknown command | v1.2.2 lacks evidence; verify availability of a 1.3.0+ release. |
| Evidence rejects Docker | Use --no-docker and Python 3.10+. |
| Evidence provenance mismatch | Regenerate inputs from exact revision/run; do not rewrite metadata. |
| Infection appears stalled | Check logs, heartbeat, runner capacity and expensive tests; heartbeat is not a progress percentage. |
| Mutation population differs | Inspect same-revision traces and skipped/uncovered statuses. Keep full gate. |
| `kcode assure` ends as incomplete (exit 2) | Read the line of each control. `unavailable` with "the control is required" names a missing tool or missing scan inputs; `error` names a command that did not complete: run that `kcode` command on its own. |
| `assure`: "a tool of this control is not installed" | Run `kcode init`. For `mutation` add Infection under `tools` in `devkit.php`; for `dependencies` put Composer on the `PATH`. Or make the control optional under `assurance`. |
| `assure`: `security-scan` is unavailable | Pass `--revision`, `--source-sha256`, `--state` and the four `--security` options. The control is optional in the `standard` profile and runs on a Linux host only. |
| `assure`: `dependencies` fails with "No installed packages found" | Composer 2.10 or newer gives exit 1 for a project with requirements and no package. Remove the control under `assurance` in `devkit.php` until the project requires a package; see [adoption limits](ADOPTION.md#limits-and-unsupported-environments). |
| `assure` refuses the settings of `devkit.php` | The message names the entry by its position. Check it against [assurance profiles](CONFIGURATION.md#assurance-profiles-unreleased) and read the result with `kcode assure --plan`. |
| `assure --evidence`: "no summary is recorded" | The reports of the run did not pass the check `--verify` makes, and the reason is printed. Declare the commit the checkout really has. |
| `assure --evidence` refuses the directory | Create it before the run and make it writable; the run replaces only its own five files there. |
| `assure --verify`: not verified | The reason names the first check that failed: see [verification](EVIDENCE.md#verification). Use the digest the run printed, the same revision, source digest and state, and the same owner documents. |
| First `kcode --docker` command takes minutes | It builds the DevKit image once; later runs reuse it. Use host mode when Docker is not needed. |

Start with kcode clean only after archiving generated reports. For corrupted generated tools, stop containers, retain committed config and locks, run kcode clean --all and kcode init. Never remove committed locks as a generic fix.

Report minimal reproducible cases with redacted config, exact versions and logs via [issues](https://github.com/KaririCode-PHP/devkit/issues). Do not attach credentials or untrusted executable coverage.
