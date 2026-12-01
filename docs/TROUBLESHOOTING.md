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

Start with kcode clean only after archiving generated reports. For corrupted generated tools, stop containers, retain committed config and locks, run kcode clean --all and kcode init. Never remove committed locks as a generic fix.

Report minimal reproducible cases with redacted config, exact versions and logs via [issues](https://github.com/KaririCode-PHP/devkit/issues). Do not attach credentials or untrusted executable coverage.
