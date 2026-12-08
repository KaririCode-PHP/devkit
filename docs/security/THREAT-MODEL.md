# DevKit threat model

Status: initial STRIDE-informed model; review required. Baseline 58558ac2cb517f145892a4e4c85388c4554c2089. Assets: source, credentials, policy, dependency graphs, toolchain, evidence and PHAR releases. Actors: developer, CI runner, maintainer, external provider and untrusted contributor.

| Boundary | Threat | Mitigation / acceptance evidence |
|---|---|---|
| Checkout -> CLI | Executable devkit.php, autoload, plugin, root config | Explicit trust decision before executing project code; sentinel test in untrusted mode |
| CLI -> executable | PATH/vendor substitution | Verified origin and pinned tools for strict mode; adversarial stub tests |
| CLI -> process | Hung process, oversized output, inherited credentials | Deadlines, output limits, environment allowlist; timeout and flood fixtures |
| CLI -> filesystem | Symlink escape, path injection, evidence overwrite | Root containment, safe paths, private temp directories; traversal and link fixtures |
| Host -> Docker | Writable mount, privilege or socket access | Read-only scanner profile, minimal privileges, no Docker socket by default |
| Scanner -> network | Disclosure, stale or unavailable advisories | Explicit network policy; snapshot identity and age; offline error tests |
| Scanner -> report | Malicious output, leaked secret, forged diagnostic | Bounded parsing, redaction, escaped paths, schema verification |
| Policy -> gate | Silent skips, suppressions, false approval | Explicit execution states, fail closed for required controls, expiry and review |
| CI -> release | Mutable Actions, overbroad token, artifact replacement | Pin actions, least privilege, exact revision, signed provenance verification |
| Portal -> consumer | Proprietary evidence disclosure | Explicit publication admission, minimal projection, no automatic upload |

Existing Docker mode is not a sandbox. Existing PHP configuration and project tools are trusted-code execution. Use the explicit startup refusal mode only with a trusted independent launcher and PHP runtime; it performs no scan. Do not execute normal DevKit project commands against untrusted repositories with credentials or privileged access. No sandbox or automatic trust inference is provided. Scan results are not proof of absence. Threats above are hypotheses and observed trust boundaries, not confirmed exploits.

Initial mitigation candidate: bounded provider execution limits captured output, requests direct-child termination on timeout and uses explicit environment. Descendants, filesystem/network access, total memory/CPU, and provider trust remain unresolved. Do not use this primitive as a sandbox.

Pinned provider admission rejects mismatched bytes and unsafe path or file mode before bounded execution. The trusted digest source and protected installation are prerequisites. Directory ACLs, dependencies and verify-to-execute races remain open threats; no authentication of the publisher is claimed.

CI hardening candidate: pinned actions, nonpersistent checkout credentials, explicit read-only CI tokens and release job separation reduce exposure. Release publisher compares candidate job-output digests and rechecks exact main gates. Upstream runtime dependencies, repository permissions, branch/ruleset configuration, release race windows and trust in maintainers remain open. See [SPEC-012](../spec/SPEC-012-ci-security-hardening.md).
