# Continuous integration

[Handbook](README.md) · [Releases](RELEASES.md) · [Mutation](MUTATION.md)

## Pinned baseline

This example pins the PHAR of release 1.16.0, by the digest its `kcode.phar.sha256` asset publishes, and the action commits this repository's own workflows use. The digest is committed with the workflow, so a replaced asset fails the step. Commit appropriate project and toolchain locks and meaningful tests.

```yaml
name: Quality
on: [push, pull_request]
permissions:
  contents: read
jobs:
  quality:
    runs-on: ubuntu-24.04
    steps:
      - uses: actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1
        with:
          persist-credentials: false
      - uses: shivammathur/setup-php@f3e473d116dcccaddc5834248c87452386958240
        with:
          php-version: '8.4'
          coverage: pcov
          tools: composer:v2
      - name: Install verified kcode
        run: |
          curl --retry 3 -fsSLo kcode.phar https://github.com/KaririCode-PHP/devkit/releases/download/v1.16.0/kcode.phar
          echo 'e9d72e9659fe9c7470d5f7a92a79d08d771c7bab61749243faadc2c8b6b9dd34  kcode.phar' | sha256sum -c -
          sudo install -m 0755 kcode.phar /usr/local/bin/kcode
      - run: composer validate --strict
      - run: composer install --no-interaction --prefer-dist
      - run: kcode --no-docker init
      - run: kcode --no-docker quality
      - run: composer audit --locked
      - run: composer audit --locked --working-dir=.kcode
```

Audit both dependency graphs explicitly. Review action SHAs when upgrading. Pin PHP and environment more tightly for patch-level reproducibility. Do not download latest in mandatory CI. Cache Composer downloads with appropriate lock/environment keys, not stale coverage or incompatible vendor directories.

```mermaid
flowchart TD
    A["Local or staging preflight"] --> B{"Syntax, style, analysis, tests pass?"}
    B -->|No| C["Fix before expensive gates"]
    B -->|Yes| D["Mandatory CI and full mutation policy"]
    B -->|Yes| E["Optional distributed diagnostics"]
    E --> F["Compare evidence"]
    D --> G{"Required checks pass?"}
    G -->|No| C
    G -->|Yes| H["Reviewed merge"]
    F -.-> H
```

Preflight is not a substitute for CI. Preserve required gate names, enforce them in branch rules and promote only the exact reviewed commit. Optional diagnostics may run independently; compare with evidence from the same revision and toolchain. Never use filtered or historical results as full current acceptance.

Releases from 1.3.0 on also have `kcode complexity`, `kcode secret:scan`, `kcode sbom`, `kcode coverage:evidence` and `kcode evidence`. `kcode quality` runs none of them: add them as explicit steps where the project needs them. Record commit, run attempt, configuration and digests; restrict artifact access and retention. See [Evidence](EVIDENCE.md).

## Unified assurance run in CI

[`kcode assure`](CLI.md#unified-assurance-run) needs release 1.4.0 or later, which the baseline
above pins. With such a launcher, one step runs the controls of a profile and records the result. It follows
`kcode --no-docker init` and takes the place of `kcode --no-docker quality` and of the audit of the
project dependencies: the `dependencies` control is `kcode security`, which runs `composer audit` on
the installed packages. Keep the audit of `.kcode/composer.lock`, or give the run the owner documents
of the [security scan](security/SECURITY-SCAN.md) with the `composer-audit-toolchain` provider.

```yaml
      - name: Assurance run
        id: assure
        run: |
          mkdir -p build/assurance
          status=0
          kcode --no-docker assure --evidence=build/assurance \
            --revision="$(git rev-parse HEAD)" \
            --source-sha256="$(git archive --format=tar HEAD | sha256sum | cut -d' ' -f1)" \
            --state=clean > assure.log || status=$?
          cat assure.log
          sed -n 's/^Summary SHA-256: /sha256=/p' assure.log >> "$GITHUB_OUTPUT"
          exit "$status"
```

The step fails when the run does: exit 1 for findings, exit 2 for an incomplete run. Upload
`build/assurance` with the artifact action your workflow already pins, also when the step failed, and
expose `steps.assure.outputs.sha256` as a job output so that the digest travels apart from the files.
A later job, or whoever receives the directory, checks it with
`kcode assure --verify=<directory> --sha256=<digest>` and the source it expects; that needs no
checkout and runs no tool. The [assurance summary](EVIDENCE.md#assurance-summary) describes
the files, the checks and what they do not establish. Declare `--state=clean` for a clean checkout
only. The run is not a release gate: the admission of a built artifact stays with
`kcode security:release`.

## Workflows of this repository

This repository has three workflows. CI (`ci.yml`) and Code Quality (`code-quality.yml`) run for pushes and pull requests to `main`; Code Quality also runs for pushes to `feature/**` branches and on manual dispatch. Release (`release.yml`) is described in [Releases](RELEASES.md). Every action is pinned to a full commit, every checkout drops its credentials, every job has a time limit, and CI and Code Quality cancel a superseded run of the same event and ref. Both run with a read-only token (`contents: read`). The one exception is the attestation job of CI: it runs for pushes to `main` only, holds `id-token: write` and `attestations: write` and runs no project code. The explicit Composer installs disable plugins and scripts; the Composer install that `kcode init` runs is not changed by these flags. Release publishing promotes the exact PHAR admitted by main CI (since 1.12.0), checks its digests and provenance, and rechecks the gates of `main`. The workflows are not branch or ruleset protection. The reasoning and the requirements are in [ADR-019](adr/ADR-019-ci-security-hardening.md) and [SPEC-012](spec/SPEC-012-ci-security-hardening.md).

Code Quality has one job each for the validation of `composer.json` and of the platform requirements and for the audit of the project lock, and a summary job that fails unless both succeeded. CI audits the toolchain lock. Both locks are committed (since 1.16.1, [ADR-046](adr/ADR-046-committed-locks.md)), so each run installs the same versions.

The quality job of CI (`Quality Pipeline`) installs dependencies, then runs three preflights that load the official Contract: `php tests/security-regression.php`, `php tests/security-orchestrator.php`, and `php tests/security-composer.php`. They need Linux and PHP 8.4 or newer. The job then runs the real-tool test of the Composer provider with the Composer of the runner (`tests/security-composer-real.php`), then `kcode init`, the audit of the toolchain lock, the style check and the static analysis with the configurations committed at the root (PHPStan at `level: max` and Psalm at `errorLevel="1"`, no baseline, for `src/` and, since 1.16.1, the bundled scripts, the PHAR builder and the launcher, see [ADR-047](adr/ADR-047-scripts-meet-the-gate.md)), then `kcode spec:check`, Rector, the complexity budgets of `src/`, `kcode perf:audit` on `src/`, the secret scan, the documentation lint and examples, the fail-closed suite (`kcode test --group=fail-closed`, the tests that inject a fault into a security path and expect a denial), and the tests with coverage, after which `tests/coverage-floor.php` fails the job when the line coverage of `src/` is under 95%. `kcode spec:check`, `kcode perf:audit` and the fail-closed suite run since 1.7.0. See [security regression](security/SECURITY-REGRESSION.md) for what the preflights cover and what they do not.

The job `Branch Coverage` (unreleased) counts the branches of `src/` with Xdebug, which PCOV cannot, and fails when one of its directories is under 90%. It measures each test file in a process of its own and uploads every result as the artifact `branch-coverage`, kept for 90 days, also when it fails. *Re-run failed jobs* starts from those results and measures only the test files without one. `report.json` in the artifact lists each directory and every branch that no test took. See [ADR-051](adr/ADR-051-branches-counted-in-parts.md).

The jobs `Performance Rule Proof` (since 1.7.0; two jobs with half of the measurements each since 1.16.1) install Valgrind and run `tests/performance-proof.php`, which proves each rule of `kcode perf:audit` by measurement: the scanner reports every flagged workload of the rule and no clean one, and Valgrind counts the instructions of both forms at three sizes, without OPcache, with OPcache and with the tracing JIT, where the flagged form must grow quadratically and the clean form linearly. They upload every count as the artifacts `performance-proof-1` and `performance-proof-2`. See [SPEC-015](spec/SPEC-015-performance-audit-and-evidence.md#4-proof-of-a-rule).

The mutation campaign runs divided over six runners (since 1.16.1; one job before that): `Mutation Plan`, six `Mutation Shard` jobs and `Full Mutation Campaign`, which decides. See [Mutation](MUTATION.md#devkit-self-testing).

The PHAR job (`PHAR Build Smoke Test`) does not wait for the other gates (since 1.16.1). The attestation of the candidate waits for it, the quality job, `Branch Coverage`, `Full Mutation Campaign`, both performance proofs and the Composer transport proof. It compiles the PHAR, checks that it holds no `.git` or `.github` path (since 1.7.0), smoke-tests it and runs the real-tool regressions through the source launcher and through the PHAR. The security scan regression uses Gitleaks verified by SHA-256 and Semgrep installed from `tests/semgrep-pip.lock` with `pip --require-hashes`. The [container image scan](security/ADVANCED-CHECKS.md) regression uses a Trivy release verified by SHA-256; that step downloads the Trivy vulnerability database (145 MiB, measured on 2026-12-08) and reads one pinned public image from its registry. The [authorized application scan](security/ADVANCED-CHECKS.md#authorized-application-scan-kcode-securitydast) regression uses a ZAP release verified by SHA-256 (a download of 252 MB) and the Java 17 of the runner; that step attacks two disposable applications the test serves on the loopback interface of the runner and nothing else. The evidence and SARIF files of these three regressions are then validated against their schemas. The supply-chain regression checks the SBOM, the dependency review and the release admission with a GitHub CLI release verified by SHA-256, and the job assembles the release candidate of the revision. That step is the security gate of this repository (since 1.7.0): `tests/security-self-scan.php` runs `kcode security:scan` through the PHAR on the committed tree with the six providers required and a policy under which a finding of severity `low` or higher blocks, stricter than the `medium` the specification asks for, and the job fails unless the result is `passed`. The script writes the scan configuration and policy beside the evidence and pins the runner's Composer, which the pinned `setup-php` action installs, and the Psalm of `vendor/`, by the digest it computes in the same step; Gitleaks and Semgrep are the pinned installs above. That is not the owner-anchored setup that the [unified security scan](security/SECURITY-SCAN.md#owner-documents) requires, where no digest may come from the change under scan: here the workflow is the owner's document, guarded by review. For pushes to `main`, two further jobs attest that candidate and check that `kcode security:release` admits it; nothing is published: see [supply chain](security/SUPPLY-CHAIN.md#validation). All of this runs in the CI workflow; there is no separate security workflow. An opt-in example for consumer projects is in the [unified security scan](security/SECURITY-SCAN.md#ci-example-opt-in) guide.

The same job runs `kcode assure` through the PHAR on this repository: the plan of both
profiles, the `fast` profile with `--evidence` for the commit under test, the verification of that
summary, its refusal for another state of the source, and the validation of `assurance.json` against
its [schema](schema/assurance-summary-1.0.schema.json). The two
[consumer validations](security/SECURITY-REGRESSION.md#p5--unified-assurance-run-and-consumer-acceptance)
install a Symfony application and two toolchains from the network; they are run locally and in no CI
job.
