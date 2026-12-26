# Security policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

This policy follows §24.5 of the KaririCode Specification 4.8.1. `composer.json` declares ASVS level 1
under `extra.kariricode` (since 1.7.0): every level 1 requirement of OWASP ASVS 5.0.0 is mapped below to
the test that verifies it, or shown not to apply. A requirement without a test is not claimed.

## Supported versions

Security fixes target the latest stable release and the current development branch. Older releases are not guaranteed fixes; upgrade to the latest supported release. Check [Releases](https://github.com/KaririCode-PHP/devkit/releases) for the current stable version. Unreleased development builds are not supported production distributions.

## Reporting a vulnerability

Do not open a public issue containing vulnerability details, credentials, exploit material or affected customer data.

Report it through GitHub's [private vulnerability reporting](https://github.com/KaririCode-PHP/devkit/security/advisories/new), enabled for this repository since 2026-12-09. You can also email [security@kariricode.org](mailto:security@kariricode.org). Never post sensitive information publicly to obtain a response. The repository maintainer handles the reports.

Include affected version or commit, affected component, impact, reproduction in an authorized isolated environment, prerequisites and any suggested remediation. Redact credentials, personal data and unrelated system details. Do not send live secrets or test systems without authorization.

## Coordinated response

The proposed maintainer process is documented in [Vulnerability response](docs/security/VULNERABILITY-RESPONSE.md). The objectives are acknowledgement within 7 calendar days and initial triage within 14 calendar days, subject to maintainer capacity; these are targets, not guaranteed service levels. Coordinate publication with the reporter, prioritizing active exploitation and user safety. Do not disclose identifying information without consent.

Security fixes should include regression tests and affected/fixed version guidance. Advisory publication and CVE assignment are conditional on applicability and maintainer review. No bounty, legal safe-harbor promise or blanket authorization to test third-party systems is offered.

Devkit checks reduce specific risks; neither a clean report nor a passing pipeline constitutes a security certification.

## Remediation time frames

These are maintainer targets, counted from the day an advisory is published or a report is confirmed (ASVS 15.1.1):

| Weakness | Target |
|---|---|
| Vulnerability in `kcode` itself, critical or high | A fixed release within 14 days |
| Vulnerability in `kcode` itself, medium or low | A fixed release within 60 days |
| Advisory against a package of the development or toolchain lock | Updated or replaced before the next merge to `main`: CI fails while the advisory applies |
| Pinned external tool (Gitleaks, Semgrep, Trivy, ZAP, GitHub CLI) with a security fix | Pin moved within 30 days |
| Component version without an advisory | Updated within 90 days of a new major or minor release |

The release gate requires passing CI and a complete security verdict. Known blocking findings prevent release.

## Threat model

The full model, informed by STRIDE, is in [Threat model](docs/security/THREAT-MODEL.md). Its assets are
the scanned project's source, credentials and dependency graphs, the owner's security policy and
configuration, the toolchain under `.kcode/`, the security evidence and the released PHAR. Its actors are
the developer, the CI runner, the maintainer, an external tool, an AI agent connected through `kcode mcp`,
and an untrusted contributor. Its trust boundaries include the checkout and the CLI, the CLI and each
process it starts, the CLI and the file system, a tool report and the policy gate, the MCP client and the
CLI, and CI and the release.

The project's own code is trusted: `devkit.php`, the autoloader and the tool configurations run as the
project's code, and `kcode` is no sandbox. Everything else that crosses a boundary is data: `composer.json`,
tool reports, the owner's documents, MCP messages and the targets of an active scan. The threats are
hypotheses drawn from those boundaries, not confirmed exploits.

| STRIDE | Threat | Control in kcode | Residual risk | ASVS 5.0 |
|---|---|---|---|---|
| Elevation | A repository under review runs code through `devkit.php`, its autoloader or a root configuration | `--untrusted` refuses every project command before reading configuration or provisioning a tool | Ordinary commands run the project's code as trusted; there is no sandbox | 8.3.1 |
| Tampering | A name in `composer.json` changes the structure of a generated XML, PHP or NEON file | Every name is encoded for the format it is written into | A format kcode does not generate is not covered | 1.2.1 |
| Elevation | An argument reaches a shell and runs a command | Processes start from an argument list, without a shell; a NUL byte is refused | The tool started may still interpret its own arguments | 1.2.5 |
| Spoofing | A security tool is replaced through `PATH` or `vendor/` | Each provider is pinned by absolute path and SHA-256, checked before it starts | The time between the check and the start; the publisher is not authenticated; the libraries behind a launcher are not measured | 11.4.1 |
| Tampering | A missing, crashed or forged tool report lets a scan pass | A report that cannot be trusted ends the check `incomplete`, and `incomplete` never passes | A tool that runs and misses a finding | 2.2.1 |
| Denial of service | A hung tool, an endless output or an oversized document stops the run | Deadlines, combined output budgets and size limits on every document read | Descendant processes, total memory and CPU are not limited | 5.2.1 |
| Tampering | A symbolic link or a `..` path makes kcode read, write or remove outside the project | Removal and scan scope never follow a link; a finding path with `..` is refused | A race between the check and the use of a path | 5.3.2 |
| Repudiation | Evidence of a scan is altered or reused for another revision | Canonical evidence bound to the revision, the source digest, the policy and the run; the decision is recomputed against a digest carried apart | A digest is not a signature: whoever replaces both the record and its digest replaces the result | 11.4.1 |
| Elevation | An AI agent connected through `kcode mcp` changes the project or runs an arbitrary program | A fixed tool catalog with no such command; an unknown tool or argument is refused; the server refuses `--untrusted` mode | A tool of the catalog runs the project's code, as `kcode test` does | 8.2.1 |
| Elevation | An active scan is pointed at a system nobody authorized | The owner's authorization document, admitted by its digest, lists the targets, and only loopback origins are admitted | An owner who authorizes a target they do not control | 8.2.2 |
| Information disclosure | A secret reaches a report, the evidence or a tool | Gitleaks findings are fully redacted, raw tool output is never recorded, and each tool gets an explicit environment | A secret a tool writes to its own files | 15.3.1 |
| Tampering | A vulnerable or replaced dependency ships in a release | Audit of both locks, the security gate on the candidate, pinned actions, build provenance attested through Sigstore, and a release admission that rechecks it | Upstream compromise before an advisory exists; the locks are not committed | 15.2.1 |
| Information disclosure | The PHAR carries version-control metadata | The PHAR holds `src/`, `bin/kcode`, `LICENSE` and the bundled resources only, and CI fails on a `.git` or `.github` path in it | None known | 13.4.1 |

## Experimental architecture checks

`EvidenceCommandTest` verifies local input limits, catalog membership and the
separation between preflight and admission. `AttestedAdmissionReportTest` uses
a GitHub CLI stand-in to exercise the signer, subject, artifact and replay
checks together. These tests do not establish an independent signature or
authorize a release.

## ASVS 5.0 map

The tests named below are in `tests/Unit` and `tests/Integration` unless a path says otherwise. `CI` names
a step of the [CI workflow](.github/workflows/ci.yml). The tests of the PHPUnit group `fail-closed` inject a
fault into a security path and expect a denial or a refusal; CI runs them as their own step (since 1.7.0).

### Level 1, claimed

| Requirement | How kcode meets it | Verified by |
|---|---|---|
| 1.2.1 Output encoding for XML | Generated XML, PHP and NEON encode every name they write | `GeneratedConfigEncodingTest` (six tests) |
| 1.2.2 Encoding of URLs | Portal routes encode each segment with `rawurlencode`, after a tag is admitted against an allow-list | `DocumentationReleaseIdentityTest::acceptsOnlyAVersionTagWithoutBuildMetadata`, `::refusesAnythingButAVersionTagBeforeItAsksGit` |
| 1.2.3 Encoding of JSON | Every JSON document is written with `json_encode` and `JSON_THROW_ON_ERROR`; MCP answers malformed input as JSON-RPC requires | `McpProtocolTest::answersMalformedMessagesAsJsonRpcRequires`, `JsonOutputTest::listsEveryCommandAsJsonWithoutAProject` |
| 1.2.5 OS command injection | Processes start from an argument list, never through a shell; a NUL byte in an argument is refused | `ProcessExecutorTest::executePassesEachArgumentLiterallyWithoutAShell`, `PinnedProviderExecutorTest::rejectsAnEmptyFileAndAPathWithANulByte` |
| 1.3.2 No dynamic code execution | `src/` uses no `eval`, `unserialize`, `shell_exec`, `exec`, `system` or `popen`; `devkit.php` is the project's own code, required as a file | CI `Assemble the release candidate and its evidence`: the `semgrep` provider with `kcode.php.eval-of-dynamic-code` and the other PHP rules on `src/` |
| 1.5.1 Restrictive XML parsers | The shipped code parses no XML | CI `Assemble the release candidate and its evidence`: the `semgrep` rule `kcode.php.xml-external-entities-enabled` on `src/` |
| 2.1.1 Documented validation rules | Every document kcode reads from an owner has a published JSON schema in [docs/schema](docs/schema) | `ActiveScanAuthorizationTest::isDescribedByThePublishedSchema`; CI validates the evidence, SARIF and reports against their schemas |
| 2.2.1 Positive input validation | Owner documents are refused unless they are the canonical form of their schema; decoded values are typed or refused; tool reports that cannot be trusted end `incomplete` | `SecurityConfigurationTest::rejectsUnknownFieldsDuplicateKeysAndMalformedDocuments`, `TrustedPolicyLoaderTest::refusesAPolicyThatIsNotTheCanonicalFormOfItsSchema`, `DevkitConfigTest::typedReadersRefuseASettingOfAnotherType`, `DecodedTest`, `SemgrepAdapterTest::rejectsAResultItCannotTrust` |
| 2.2.2 Validation at a trusted layer | The CLI validates every input itself; nothing relies on a client | `ToolCatalogTest::refusesAnArgumentItDoesNotAccept`, `SecurityPolicyEngineTest::refusesAnInvalidScopeOrReportList` |
| 5.2.1 File size limits | Every document is read up to a limit, tool output has a combined budget, and owner documents have a maximum size | `DocumentFileTest::readsARegularFileOfAtMostTheLimit`, `BoundedExecutorTest::outputBudgetIsCombinedAndExactLimitIsAllowed`, `ActiveScanAuthorizationTest::isNotAdmittedOverTheSizeOfAnOwnerDocument`, `SecurityEvidenceTest::rejectsOversizedEvidenceAndFindingCounts` |
| 5.3.2 Trusted file paths | Paths are built from the project root; links are not followed; a `..` path is refused | `DirectoryTreeTest::removesALinkWithoutFollowingIt`, `WorkspaceTest::removesWhatTheDirectoryHoldsWithoutFollowingLinks`, `SourceScopeTest::leavesSymbolicLinksOutOfTheScope`, `SecurityFindingTest::rejectsInvalidIdentityClassificationAndRawOutputFields` |
| 8.1.1 Documented authorization rules | [ADR-012](docs/adr/ADR-012-startup-trust-boundary.md) for the startup trust, [AI agents](docs/AI-AGENTS.md) for the MCP catalog, [Opt-in advanced checks](docs/security/ADVANCED-CHECKS.md) for the active scan authorization | The tests of 8.2.1 and 8.2.2 |
| 8.2.1 Function-level access | MCP serves a fixed catalog and refuses any other tool or argument; `--untrusted` refuses project commands | `ToolCatalogTest::exposesNoCommandThatChangesTheProjectOrRunsAnArbitraryProgram`, `McpCommandTest::isRefusedInUntrustedModeAndTakesNoArgument`, `StartupTrustTest::untrustedModeRefusesProjectCommandsBeforeConfigurationAndProvisioning` |
| 8.2.2 Data-specific access | An active scan reaches only the targets the owner's document lists, and only on the loopback interface | `ActiveScanAuthorizationTest::allowsTheTargetsItListsAndNoOther`, `::isAdmittedOnlyUnderTheDigestOfItsBytes`, `LoopbackTargetTest::refusesWhateverIsNotALoopbackOriginWithAnUnprivilegedPort` |
| 8.3.1 Authorization at a trusted layer | The decisions above are taken by the CLI process, before any tool starts | `PinnedProviderExecutorTest::denialNeverRunsTheProviderAndTamperingInvalidatesAdmission` |
| 11.4.1 Approved hash functions | SHA-256 for every pin, digest, evidence and fingerprint (SHA-1 fingerprints replaced in 1.7.0) | `PinnedProviderExecutorTest::admitsOnlyMatchingCanonicalExecutable`, `SecurityEvidenceTest::rejectsTamperingAndNoncanonicalBytesEvenWithNewDigest`, `ToolchainStateTest::fingerprintsAreSha256Digests` |
| 13.4.1 No source control metadata | The PHAR holds no `.git` or `.github` path | CI `Verify PHAR` |
| 15.1.1 Remediation time frames | [Remediation time frames](#remediation-time-frames) | This document |
| 15.2.1 Components within their time frames | Both locks are audited on every run, and the release candidate is held back by any advisory | CI `Audit resolved toolchain dependencies`; Code Quality `composer audit`; CI `Assemble the release candidate and its evidence`: the `composer-audit` and `composer-audit-toolchain` providers |
| 15.3.1 Only the required fields | Findings keep a fixed set of fields; raw tool output and secret values are never recorded; MCP returns a bounded output | `GitleaksAdapterTest::scansTheProjectDirectoryWithItsOwnConfigurationAndFullRedaction`, `SecurityFindingTest::rejectsInvalidIdentityClassificationAndRawOutputFields`, `McpProtocolTest::keepsTheEndOfALongOutputAndLeavesOutAnOversizedReport`, `BoundedExecutorTest::childEnvironmentIsExplicitAndNotInherited` |

### Level 1, not applicable

`kcode` is a command-line tool and a stdio MCP server. It serves no HTTP, keeps no user account, session
or token, stores no data for users and has no browser front end.

| Requirement | Why it does not apply |
|---|---|
| 1.2.4 Parameterized queries | kcode queries no database |
| 1.3.1 HTML sanitization | kcode accepts no HTML input |
| 2.3.1 Business flow order | kcode has no multi-step flow per user |
| 4.1.1 Content-Type of HTTP responses, 4.4.1 WebSocket over TLS | kcode serves no HTTP and no WebSocket |
| 5.2.2 File type of uploads, 5.3.1 Execution of uploaded files | kcode accepts no upload |
| 11.3.1, 11.3.2 Block modes and ciphers | kcode encrypts nothing |
| 12.1.1, 12.2.1, 12.2.2 TLS of exposed services | kcode exposes no network service; Composer, which it starts, keeps `secure-http` |
| 14.2.1 Sensitive data in URLs, 14.3.1 Client storage | kcode has no client and sends no user data |
| V3 Web frontend, V6 Authentication, V7 Session management, V9 Self-contained tokens, V10 OAuth and OIDC, V17 WebRTC | kcode has none of these |
| V16 Security logging | ASVS 5.0 has no level 1 requirement in it |

### Toward level 2

Level 2 is not claimed. It would need, among others, a documented inventory of the security events kcode
records and of its cryptographic material (V11.1, V16.1), and tests for requirements this map does not
cover. Requirements of levels 2 and 3 that the controls above already meet, such as the no-shell process
start and the pinned executables, are not claimed until the level is.

## Documentation portal policy (unreleased)

The initial portal policy reader implements only the owner-document digest and declared path
checks of Specification candidate §17.7 (E-097). It does not confer portal admission.
`PortalPolicyTest::rejectsTheWrongOwnerDigestBeforeReadingTheDocument` and
`PortalPolicyTest::refusesMalformedOrIncompletePolicies` cover integrity, required controls
and malformed declarations. `PortalScopeTest` covers repository mismatch, missing files,
symlink escapes, hardlinked manifest/lock aliases, wrong owner digests at the
scope boundary and conflicting output paths. Denials belong to the `fail-closed` group.
`PortalInventoryTest` covers candidate revision/tree mismatch, owner-pinned Git,
recomputed tree identity against a coherently forged listing, replacement refs,
missing, altered, staged and ignored inputs, mode changes and linked files.
The inventory assumes a host-owned isolated checkout with no concurrent writers;
it does not claim a race-free snapshot or authenticate repository ownership.
The output inventory reuses the bounded regular-file reader. `PortalInventoryTest`
checks deterministic output inventories, distinct source identities, different
owner policies, missing and additional files, renamed and modified bytes,
filesystem aliases, nonregular files, invalid paths and resource bounds.
Byte equality does not authenticate an independently materialized output;
trusted build and publication acquisition and control evidence remain outside
this slice.

`PortalVerifierRegistryTest` checks exact owner-pinned verifier bindings for all
mandatory and explicitly added controls, rejects a tool authorized only for a
different control, and refuses invalid digests, duplicate bindings, missing
controls and unpinned tools. A valid registry is not execution evidence.
`PortalInventoryTest` also verifies control record integrity, rejects records
from other runs or with untrusted digest, altered evidence bytes, unauthorized
control/verifier, malformed status or duplicate fields. Independent semantic
verification and whole-profile admission remain separate. The PHP gates are
unchanged.

The bounded review tests in `PortalInventoryTest` exercise the separate
content, example, security, browser and pre-promotion publication bindings,
including adversarial plan, context, receipt and artifact substitutions. The
post-promotion tests reject non-passing pre-promotion outcomes, stale context,
wrong record-set digest, missing or altered acquisition receipt, candidate-local
or aliased output and incomplete or changed published files. These tests use
isolated fixture data, not a real publication. The owner must independently
authenticate the retrieval and assess the control-specific evidence.

The admission composition tests verify authenticated set and applicability
pins, reason requirements, report context, phase, subject and exit status,
duplicate or missing controls and conflicting record bytes. They also reject
pre-promotion records presented as post-promotion reports, changed artifact
bytes and an incorrect prior decision digest. The result is conditional on
independent verifier and owner authentication and actual semantic review.

## Security gate

The release candidate of every CI run is scanned with `kcode security:scan` through the PHAR it builds
(`tests/security-self-scan.php`, since 1.7.0): the six providers (`composer-audit`,
`composer-audit-toolchain`, `gitleaks`, `psalm-taint`, `semgrep`, `semgrep-config`) are required, and a
finding of severity `low` or higher blocks, stricter than the `medium` of §24.3. CI fails unless the result
is `passed`. On `main`, the release admission checks that evidence against the attested candidate.
`kcode spec:check` and the `fail-closed` suite run in the quality job.

## Supply chain

- **Runtime dependencies.** None: the `require` of `composer.json` holds PHP only
  ([ADR-002](docs/adr/ADR-002-zero-dependencies.md)). The PHAR bundles `src/`, `bin/kcode`, `LICENSE`, the
  scripts, rules, specification manifest and Agent Skill of `resources/` and an inline autoloader; the tools it runs are provisioned
  into the project's `.kcode/` at run time.
- **Locks.** The development lock and the toolchain lock are resolved anew on every CI run and are not
  committed ([ADR-021](docs/adr/ADR-021-devkit-gates-itself.md)), so a CI run is not reproducible from a
  committed lock. Code Quality audits the development lock; CI audits the toolchain lock with
  `composer audit --locked --working-dir=.kcode`, and the security gate audits both.
- **External tools.** Gitleaks, Trivy, ZAP and the GitHub CLI are downloaded at a fixed version and checked
  against a pinned SHA-256; Semgrep is installed from `tests/semgrep-pip.lock` with
  `pip --require-hashes`; every GitHub Action is pinned to a full commit.
- **SBOM.** `kcode sbom` writes the CycloneDX 1.5 inventory of the candidate, which CI validates against the
  official schema. See [Supply-chain assurance](docs/security/SUPPLY-CHAIN.md).
- **Releases.** A release is the signed tag `vX.Y.Z` on a commit of `main` whose gates passed: the
  release workflow publishes only from a tag whose signature GitHub verifies, and never creates one. It
  builds the PHAR from that commit, attests its build provenance through Sigstore, and publishes the PHAR,
  its `kcode.phar.sha256`, the bundle `kcode.phar.sigstore.json` and, from 1.8.0 on, the SBOM
  `kcode.cdx.json`. A tag never moves to another commit. v1.6.0 and v1.7.0, created as lightweight tags,
  were replaced by signed tags on the same commits. [Releases](docs/RELEASES.md) shows how to verify a
  download.
