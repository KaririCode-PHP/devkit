# Security engineering literature and standards

Status: initial research synthesis (2026-12-08), written before the security roadmap of KaririCode Devkit was implemented; not a systematic review or a compliance claim. Baseline: 58558ac2cb517f145892a4e4c85388c4554c2089. What was implemented afterwards is in the [roadmap status](../security/SECURITY-ROADMAP.md#status); its commands were released in 1.4.0.

## Research question

How can a framework-independent PHP CLI provide reproducible, policy-driven assurance while minimizing false confidence and execution risk?

| Reference | Engineering consequence |
|---|---|
| [NIST SSDF SP 800-218](https://csrc.nist.gov/pubs/sp/800/218/final) | Map practices to preparation, protection, secure production and response; evidence is required. |
| [OWASP ASVS](https://owasp.org/projects/asvs/) | Map applicable application requirements to explicit verification procedures; scanners alone cannot establish conformance. |
| [OWASP SAMM](https://owaspsamm.org/) | Assess organizational maturity separately from per-build gates. |
| [OWASP Top 10](https://owasp.org/www-project-top-ten/) | Awareness taxonomy, not an acceptance checklist. |
| [SLSA](https://slsa.dev/spec/v1.2/) | Verify build provenance, builder identity and artifact binding; do not self-assign a level. |
| [OpenSSF Scorecard](https://github.com/ossf/scorecard) | Repository hygiene signals; not a security certificate. |
| [CWE](https://cwe.mitre.org/) / [CVSS](https://www.first.org/cvss/) | Separate weakness classes and scored vulnerability severity; keep original vectors. |
| [CycloneDX](https://cyclonedx.org/specification/overview/) / [SPDX](https://spdx.dev/) | Inventory, graph and license metadata; record unknowns. |
| [SARIF 2.1.0](https://docs.oasis-open.org/sarif/sarif/v2.1.0/) | Interchange format; retain provider-specific evidence. |
| [STRIDE](https://learn.microsoft.com/en-us/azure/security/develop/threat-modeling-tool-threats) | Model threats at trust boundaries. |
| [Composer safe usage](https://getcomposer.org/doc/faqs/how-to-install-untrusted-packages-safely.md) | Plugins and scripts are executable; avoid trusting unreviewed checkout contents. |
| [GitHub secure use](https://docs.github.com/en/actions/reference/security/secure-use) | Pin third-party actions and minimize permissions. |

## Research literature

- *Benchmarking Static Analysis for PHP Applications Security*. Entropy 2025, 27(9), 926. [DOI 10.3390/e27090926](https://doi.org/10.3390/e27090926); [open text](https://pmc.ncbi.nlm.nih.gov/articles/PMC12468223/); [PSAbench corpus](https://github.com/xjzzzxx/PSAbench). The entropy-aware evaluation addresses uncertainty in PHP SAST evaluation. The published benchmark was named as a candidate, to be used after a license and reproducibility review; the repository records no such review and no run of it. The measurements that exist use the corpus and the probes of this repository: see [observed detection](../security/SECURITY-REGRESSION.md#observed-detection) and the [P4 record](PHP-SECURITY-RESEARCH.md#p4--semantic-security-research).
- [OWASP Benchmark](https://owasp.org/www-project-benchmark/) provides a labeled positive/negative methodology; Java/Python results cannot be assumed to transfer to PHP.

## Method and limitations

Use primary specifications and upstream manuals; record edition, revision, license and retrieval date in each provider experiment. No tool ranking or empirical measurements were performed for this initial synthesis. No universal detection guarantee follows from benchmark results.

The synthesis asked for the specifications and licenses to be rechecked at implementation. What the repository records of that: the SBOM follows CycloneDX 1.5 and the scans export SARIF 2.1.0, both validated in CI against the official schema files, which are fetched at a fixed revision and checked by SHA-256; the release admission expects the SLSA provenance v1 predicate; and a license is stated for Trivy and ZAP only. See [Supply-chain assurance](../security/SUPPLY-CHAIN.md), [Security regression and acceptance](../security/SECURITY-REGRESSION.md) and [Opt-in advanced checks](../security/ADVANCED-CHECKS.md) for those records, the [provider evaluation](SECURITY-TOOL-BENCHMARK.md) for what became of each candidate tool, and the [research record](PHP-SECURITY-RESEARCH.md) for the benchmark protocol and the measurements made on the research probes.
