# Troubleshooting

[Handbook](README.md) · [CLI](CLI.md)

First record the environment KaririCode Devkit runs in:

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
| `No composer.json found in "<directory>". Run from a PHP project root.` | Run `kcode` from the project: the root is the nearest parent directory that holds `composer.json`. `--help` and `--version` work without a project. |
| `Binary "<name>" not found in .kcode/vendor/bin/ or vendor/bin/.` from `kcode run`, or `Binary not found for "<tool>".` | Run `kcode init` and read its output. For a tool outside the default toolchain, first add its Composer package under `tools` in `devkit.php`. |
| `Cannot write to "<path>". Check filesystem permissions.`, or `Cannot read "<path>"` with the same advice | `kcode` stopped at that path: it did not report a change that it had not made, or take the file for absent. Since 1.16.1 this holds for every file that `init`, `clean` and `migrate` write; for `.kcode/`, which `test`, `analyse`, `cs:fix`, `quality`, `run`, `rector`, `format`, `complexity`, `perf:audit`, `assure` and the container commands can write before their work; and for the files that the [changelog](../CHANGELOG.md) of 1.16.1 names, such as `composer.json`, `devkit.lock` and `.gitignore`. Earlier releases went on without the file, or with the old one. A file that a container wrote as root is a usual cause: give it back to your user, then run the command again. |
| `Cannot start "<program>".` | The program is not on the `PATH`, or this user may not run it: `python3` for `kcode evidence`, Docker for `kcode up`, `down`, `shell`, `exec`, `ps` and `logs`. |
| CI runs another tool version than the workstation | Commit `devkit.lock` (`kcode init --lock`): a committed lock is installed exactly on every machine. Then compare the PHP version and extensions, the PHAR digest and the generated `.kcode/composer.json`. |
| `Invalid devkit.php key "<key>": Expected ...` or `Invalid KCODE_DOCKER: Expected ...` | The setting is present and wrong, and `kcode` does not replace it by the default. Correct it against [Configuration](CONFIGURATION.md#settings), or remove it to use the default. A wrong `tools` entry and a wrong value of `KCODE_DOCKER` or `KCODE_NO_PROVISION` are refused too (since 1.15.0; earlier releases ignored them). |
| A tool does not use the expected configuration | The generated file in `.kcode/` is used unless `devkit.php` sets `'root_configs' => true` and the root config exists; with that setting `kcode init` lists the root configs in use. Do not edit the files in `.kcode/`: `kcode init` writes them again. |
| PHPStan stops because an excluded path does not exist | Since 1.2.2 every `exclude_dirs` entry is generated as optional, so the path comes from a root `phpstan.neon` used through `root_configs`: correct its `excludePaths`. With an older launcher, upgrade or set `'exclude_dirs' => []`. |
| No coverage report | Without PCOV or Xdebug in coverage mode, `kcode test` adds `--no-coverage` so that the tests still run. Enable PCOV, or set `XDEBUG_MODE=coverage`, and run `kcode test --coverage`: the HTML report is written to `.kcode/build/coverage`. |
| `The profiling workload exited with status 134; evidence is incomplete.`, or 139 | Excimer 1.2.3 aborts PHP now and then while the machine is busy. On PHP 8.4.27, with twelve runs at a time, 198 of 1,500 runs aborted with 1.2.3 and none of 1,500 with 1.2.6 (measured on 2026-12-30). Update the extension with `pecl upgrade excimer`. |
| Docker is unavailable, or `kcode up` ends with `docker compose up failed (exit <n>).` | Check that Docker with Compose v2 is installed, that the daemon is reachable and that the project directory can be bind-mounted. Run on the host with `--no-docker` when the container is not needed. |
| PHAR permission failure | Verify the digest and the file permissions, or run it with `php kcode.phar`. |
| `Unknown command: <name>` | The launcher is older than the release that introduced the command: 1.3.0 introduced `complexity`, `secret:scan`, `sbom`, `coverage:evidence` and `evidence`; 1.4.0 introduced `assure`, the `security:*` commands other than `security`, and the `docs:*` commands; 1.5.0 introduced `agent:skill` and `mcp`; 1.6.0 introduced `spec:check` and `docs:examples:run`; 1.7.0 introduced `perf:audit` and `perf:cachegrind`; 1.9.0 introduced `adoption:review`; 1.10.0 introduced `perf:profile`; 1.12.0 introduced `config:providers`. Check `kcode --version` and install a current [release](RELEASES.md). A command marked "(unreleased)" in the [CLI reference](CLI.md) is in no release and needs a PHAR [built from source](BUILDING.md); `kcode --help` lists the commands of the launcher in use. |
| `Evidence tools require host Python 3. Use --no-docker explicitly.` | Run `kcode --no-docker evidence <operation>`. The scripts need Python 3.10 or newer on the host. |
| An evidence operation ends with `evidence provenance mismatch` or `validation provenance mismatch` | Its inputs do not carry the same revision and run identity. Produce every input again from the same revision and run; do not edit the recorded values. |
| Infection appears stalled | Under `kcode evidence mutation-orchestrator`, the line `Infection running: <n>s elapsed (heartbeat)`, printed every 15 seconds, shows that the process is alive, not how far it is. Check the Infection log, the capacity of the runner and expensive tests. |
| Mutation population differs | Compare the traces of the same revision and the skipped and uncovered statuses: see [Mutation](MUTATION.md). Keep the full gate. |
| `kcode assure` ends as incomplete (exit 2) | Read the line of each control. `unavailable` with "the control is required" names a missing tool or missing scan inputs; `error` names a command that did not complete: run that `kcode` command on its own. |
| `assure`: "a tool of this control is not installed" | Run `kcode init`. For `mutation` add Infection under `tools` in `devkit.php`; for `dependencies` put Composer on the `PATH`. Or make the control optional under `assurance`. |
| `assure`: `security-scan` is unavailable | Pass `--revision`, `--source-sha256`, `--state` and the four `--security` options. The control is optional in the `standard` profile and runs on a Linux host only. |
| `assure`: `dependencies` fails and Composer prints `No installed packages found` | Composer 2.10 or newer gives exit 1 for a project with requirements and no package. Remove the control under `assurance` in `devkit.php` until the project requires a package; see [adoption limits](ADOPTION.md#limits-and-unsupported-environments). |
| `assure` refuses the settings of `devkit.php` | The message names the entry by its position. Check it against [assurance profiles](CONFIGURATION.md#assurance-profiles) and read the result with `kcode assure --plan`. |
| `assure --evidence`: "no summary is recorded" | The reports of the run did not pass the check `--verify` makes, and the reason is printed: see [verification](EVIDENCE.md#verification). When a report is bound to another commit than the declared one, declare the commit the checkout really has. |
| `assure`: `--evidence must name an existing directory in which this command can replace its own files.` | Create the directory before the run and make it writable; the run replaces only its own seven files there. |
| `assure --verify`: not verified | The reason names the first check that failed: see [verification](EVIDENCE.md#verification). Use the digest the run printed, the same revision, source digest and state, and the same owner documents. |
| First `kcode --docker` command takes minutes | It builds the Devkit image once; later runs reuse it. Use host mode when Docker is not needed. |

Start with `kcode clean` only after archiving generated reports. For corrupted generated tools, stop the containers with `kcode down`, keep the committed configuration and locks, then run `kcode clean --all` and `kcode init`. Never remove committed locks as a generic fix.

Report minimal reproducible cases with redacted config, exact versions and logs via [issues](https://github.com/KaririCode-PHP/devkit/issues). Do not attach credentials or untrusted executable coverage.
