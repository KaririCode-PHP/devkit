# Security provider evaluation

Status: candidate matrix, not measured results. A provider is admitted only after a version-pinned integration, license review, positive/negative fixtures, error handling and reproducible measurements.

| Candidate | Scope | Upstream reference | Decision |
|---|---|---|---|
| Composer audit | PHP SCA | [CLI](https://getcomposer.org/doc/03-cli.md#audit) | Existing; normalize policy and operational outcomes |
| Psalm | Taint | [Security analysis](https://psalm.dev/docs/security_analysis/) | Priority; verify actual locked 6.x capabilities |
| PHPStan | Static rules | [Docs](https://phpstan.org/user-guide/getting-started) | Existing; targeted rules, not universal SAST |
| Gitleaks | Secrets, Git history | [Repository](https://github.com/gitleaks/gitleaks) | Candidate; redact values |
| OSV-Scanner | SCA | [Docs](https://google.github.io/osv-scanner/) | Candidate; validate Composer and offline database behavior |
| Semgrep CE | PHP SAST | [Docs](https://semgrep.dev/docs/) | Candidate; distinguish engine and rules licenses, interfile limits |
| zizmor | GitHub Actions | [Docs](https://docs.zizmor.sh/) | Candidate; workflow fixtures |
| Trivy | Images, IaC, licenses | [Docs](https://trivy.dev/) | Optional infrastructure profile |
| OpenSSF Scorecard | Repository posture | [Repository](https://github.com/ossf/scorecard) | Optional governance, network-aware |
| Cosign | Artifact verification | [Docs](https://docs.sigstore.dev/cosign/) | Candidate; pin issuer and identity |
| ZAP | DAST | [Docs](https://www.zaproxy.org/docs/) | Optional, explicitly authorized isolated target |
| PHP-Fuzzer | Fuzzing | [Repository](https://github.com/nikic/PHP-Fuzzer) | Research; runtime compatibility pending |
| SonarQube | Comparative reference | [Docs](https://docs.sonarsource.com/) | No required server |
| Snyk | Comparative reference | [Docs](https://docs.snyk.io/) | No required SaaS |

Record exact binary digest, version, ruleset, advisory snapshot, command, target revision, runtime, environment, network requirements, exit mapping, CPU/memory, license and raw output disclosure policy. Missing or unsupported providers cannot count as passed. Never install external scanners implicitly. No comparative test has been run.
