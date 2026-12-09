# Continuous integration

[Handbook](README.md) · [Releases](RELEASES.md) · [Mutation](MUTATION.md)

## Pinned baseline

This example uses the published v1.2.2 PHAR and action commits used by Parser CI. Commit appropriate project and toolchain locks and meaningful tests.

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
          curl --retry 3 -fsSLo kcode.phar https://github.com/KaririCode-PHP/devkit/releases/download/v1.2.2/kcode.phar
          echo '11b889f49c9d11445dabac3ac8c725819cd5e33d30eee609db49691746423487  kcode.phar' | sha256sum -c -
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

After verifying the v1.3.0 or later release, add explicit complexity, secret scan, SBOM and evidence steps as appropriate. Record commit, run attempt, configuration and digests; restrict artifact access and retention. See [Evidence](EVIDENCE.md).

## Unified assurance run in CI (unreleased)

With a DevKit release that has [`kcode assure`](CLI.md#unified-assurance-run-unreleased), one step
runs the controls of a profile and records the result. It follows `kcode --no-docker init` and takes
the place of `kcode --no-docker quality` and of the audit of the project dependencies: the
`dependencies` control is `kcode security`, which runs `composer audit` on the installed packages.
Keep the audit of `.kcode/composer.lock`, or give the run the owner documents of the
[security scan](security/SECURITY-SCAN.md) with the `composer-audit-toolchain` provider.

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
checkout and runs no tool. The [assurance summary](EVIDENCE.md#assurance-summary-unreleased) describes
the files, the checks and what they do not establish. Declare `--state=clean` for a clean checkout
only. The run is not a release gate: the admission of a built artifact stays with
`kcode security:release`.

## DevKit's own CI hardening candidate (unreleased)

See [ADR-019](adr/ADR-019-ci-security-hardening.md) and [SPEC-012](spec/SPEC-012-ci-security-hardening.md). The project workflows retain required names, use pinned actions, read-only CI permissions, nonpersistent credentials, bounded jobs and cancellation of superseded runs for the same event/ref. The explicit Composer installs disable plugins/scripts, and CI audits the resolved project and toolchain locks. Existing kcode init provisioning is not changed by these flags. Do not equate a generated lock with a committed reproducible toolchain. Release publishing compares the candidate job's expected artifact digests and rechecks main gates. No branch rules or organization settings were changed.

Run the dependency-free Linux PHP 8.4+ security integration preflight with `php tests/security-regression.php` before dependency installation. It is included in the existing CI quality job; see [security regression](security/SECURITY-REGRESSION.md) for limitations and closure gates.

The existing PHAR job also runs the security scan regression with real tools: Gitleaks verified by SHA-256, Semgrep installed from `tests/semgrep-pip.lock` with `pip --require-hashes`, then schema validation of the evidence and SARIF files. The same job runs the [container image scan](security/ADVANCED-CHECKS.md) regression with a Trivy release verified by SHA-256; that step downloads the Trivy vulnerability database (145 MiB) and reads one pinned public image from its registry. It also runs the [authorized application scan](security/ADVANCED-CHECKS.md#authorized-application-scan-kcode-securitydast) regression with a ZAP release verified by SHA-256 (a download of 252 MB) and the Java 17 of the runner; that step attacks two disposable applications the test serves on the loopback interface of the runner and nothing else. No workflow was added. An opt-in example for consumer projects is in the [unified security scan](security/SECURITY-SCAN.md#ci-example-opt-in) guide.

The existing PHAR job also runs `kcode assure` through the PHAR on this repository: the plan of both
profiles, the `fast` profile with `--evidence` for the commit under test, the verification of that
summary, its refusal for another state of the source, and the validation of `assurance.json` against
its [schema](schema/assurance-summary-1.0.schema.json). The two
[consumer validations](security/SECURITY-REGRESSION.md#p5--unified-assurance-run-and-consumer-acceptance)
install a Symfony application and two toolchains from the network; they are run locally and in no CI
job.
