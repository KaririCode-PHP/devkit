# SPEC-012: CI and release security hardening

Version: draft 0.1. Partial P0.13.

| ID | Requirement | Acceptance |
|---|---|---|
| CI-01 | All external actions referenced by full upstream commit SHA | Inspect all uses entries; validate commits upstream |
| CI-02 | CI and Code Quality contents read; checkout credentials not persisted; no pull_request_target | Workflow inspection and actual permission checks |
| CI-03 | Explicit job timeouts and per-workflow/event/ref cancellation for CI and Code Quality | Workflow inspection; observe superseded runs |
| CI-04 | Explicit installs disable scripts/plugins; audit resolved project and generated toolchain locks | CI runs and dependency report |
| CI-05 | PHAR smoke tests exercise startup trust diagnostic and expected refusal code 2 | Actual CI PHAR run |
| CI-06 | Release accepts successful same-repo main push workflow_run or eligible tag push; exact main revision and both gates required | Positive/negative release event tests |
| CI-07 | Default release permissions empty; candidate read; publisher write; no obsolete branch cleanup job | Workflow and repository permission review |
| CI-08 | Candidate exports PHAR and notes digests; publisher requires exact checksum manifest and expected bytes; reject missing/symlink files | Isolated shell tests and actual artifact handoff |
| CI-09 | Publisher rechecks both workflow conclusions and current main before publishing | Integration test against GitHub API |
| CI-10 | Preserve CI/Code Quality workflow names and existing required job names | Diff review |

Pinned action commits: actions/checkout 3d3c42e5aac5ba805825da76410c181273ba90b1; shivammathur/setup-php f3e473d116dcccaddc5834248c87452386958240; actions/upload-artifact 043fb46d1a93c77aae656e7c1c64a875d1fc6a0a; actions/download-artifact d3f86a106a0bac45b974a628896c90dbdf5c8093. These are the existing release pins, verified through upstream commit API, not a claim of latest or fully audited versions.

The job-output digest check binds the downloaded artifact to the candidate in the same trusted workflow run; it is not an independently authenticated signature. Release notes digest applies before the publisher appends its fixed installation instructions. Preserve manifest compatibility with sha256sum -c. No branch/ruleset or token settings changed. No committed lockfiles; generated locks describe that particular resolution only. No assertion of plugin-free internal legacy provisioning.

Acceptance: inspect actual workflow runs, test branch protection and required gates with maintainer authorization, and verify release candidate handoff in a nonpublishing test. Local shell fixtures can prove specific manifest checks only. Full CI, actionlint, YAML runtime semantics, PHPUnit/static analysis/PHAR and actual publication checks remain pending until run.
