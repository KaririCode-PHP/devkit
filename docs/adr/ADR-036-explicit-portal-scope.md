# ADR-036: Explicit documentation portal scope

**Status:** Proposed
**Date:** 2026-12-25

## Context

Specification candidate 4.10.0 §17.7 (E-097, merged in
[Specification #48](https://github.com/KaririCode-PHP/specification/pull/48))
defines a separate profile for non-PHP documentation portals. The existing
Composer locator must not turn the absence of a manifest into permission to
select the portal profile.

## Decision

The first implementation slice reads a separately pinned owner document
through `TrustedPolicyLoader::portal()`. Its canonical JSON member order is
schema_version, profile, repository, project_root, manifest, lock, source_formats,
output, toolchain and required. The toolchain maps identifiers to lower-case
SHA-256 digests; required contains all eight normative control identities.
Additional controls are not automatically satisfied. Path names are relative,
with a single dot permitted only for the project root. The checkout path and
repository identity must be supplied by an independently trusted caller.

`PortalScope` independently validates the supplied owner digest at its entry
point and carries that digest in the resolved scope. It resolves these declared
paths without following symlinks or choosing a PHP profile. Manifest and lock
files must be regular single-link files; hardlinked aliases are refused. An output directory may be absent before the build.
Resolution does not itself establish repository identity or a complete
inventory. The next slice, `PortalInventory::capture()`, operates only on a
host-owned isolated Linux checkout. The authenticated caller supplies the
repository identity and exact candidate commit and tree, independently of
candidate Git configuration. The owner policy pins the absolute Git
executable by SHA-256. Git metadata must be provisioned by the trusted host;
the operation does not accept linked worktrees or a candidate-controlled
Git directory. Git commands use bounded execution, an explicit environment,
and no replacement objects. The raw commit hash and reconstructed recursive
tree hashes must agree with the independently expected identities.

The pre-build inventory measures every tracked regular file without Git
filters, checks its Git blob identity, and records its SHA-256, size, Git
mode, and content-selection flag. The security scope is the whole tracked
repository, not just the declared content formats or project directory.
Missing files, altered bytes/modes, symlinks, hardlinks, submodules,
untracked or ignored inputs, and existing build output are refused. An
empty untracked directory is also refused; dependency installation and
build output belong to a later controlled stage. This slice supports
SHA-1 and SHA-256 Git repositories, at most 50,000 tree entries, at most
64 MiB per input and 512 MiB in total. Git output is bounded to 16 MiB per
command, with a 30-second deadline per command. Unsupported or excessive
input is denied, never silently omitted.

These checks are not a race-free filesystem snapshot, repository ownership
authentication, actual content verification, verification of the remaining
toolchain, or an output inventory. The caller must provide a trusted checkout
with no concurrent writers, mounts or untrusted Git metadata; the build must
consume these verified bytes in a controlled environment. This inventory
cannot authorize the build or publication by itself.

`PortalOutputInventory::capture()` consumes the verified source-inventory object
and the scope's declared output. It validates the owner/repository binding and
records every output regular file with a relative path, size and SHA-256. It uses
the same bounded read and alias checks as the source inventory, with at most
50,000 entries (including directories), 64 MiB per file and 512 MiB total.
Missing or empty output, invalid paths, nonregular files, symlinks and hardlinks
are refused. File paths are sorted independently of enumeration order.
The artifact digest is a canonical digest of the relative file inventory, without
host-specific path or permission metadata. The evidence digest additionally binds
the verified source inventory, so two candidate revisions producing the same
artifact do not have the same evidence identity.

`verify()` compares the complete byte inventory of a separately materialized
directory with that artifact digest. No rebuild, publication request or remote
discovery is performed by this method. It does not prove the output was produced
by the source or that a file tree is an independent build or the deployed site;
a trusted build and publication verifier must establish those facts and supply
a complete isolated materialization. Empty subdirectories do not affect the
published *file* inventory. An empty file tree is never admitted.

The owner also supplies an independently digested canonical verifier registry.
Its members are schema_version (1.0), owner_digest (the enrolled scope policy),
and bindings (control identifier to verifier identifier, sorted by control).
The registry maps exactly the declared required controls, including any
owner-added controls, to identifiers already pinned in the policy toolchain.
A verifier pinned to one control is not automatically authorized for another.
Duplicate members, extra or missing bindings, unknown verifier identifiers,
noncanonical documents and inconsistent owner identities are denied.
The registry binds authorization to a tool digest; it does not execute a tool,
validate its report, or grant an admission verdict.

A control record is separately authenticated by an independently supplied
record digest. Its canonical fields bind the control, authorized verifier,
reported terminal outcome, context digest, tool digest and SHA-256 of the
actual raw report bytes. The context binds the repository, candidate revision
and tree, source and artifact inventories, owner policy and registry, and a
host-selected unique run identity. Empty or oversize raw reports, malformed or
duplicate members, stale contexts, wrong verifier pins and control-level
not-applicable outcomes are refused. A valid record may report failure,
blocked or not-run; integrity checking never converts these to PASS.
The independent verifier host must authenticate the execution and its
complete work, not merely hash a candidate-asserted status. A complete control set is assembled from the independently integrity-checked
records in a single context. It requires precisely one record per owner-required
control, rejects duplicate and stale records, and preserves failed, blocked
and not-run outcomes. A deterministic set digest binds the context and the
control-to-record digest mapping independently of delivery order. A complete
set of reported passes still does not authenticate execution or prove
semantic verification. Candidate and post-publication admission orchestration
is not implemented by these primitives.

`PortalScopeVerifier::verify()` is the first scope-specific evidence recomputation.
Given an independently materialized pristine checkout and complete output, it
verifies exactly the declared executable set against the owner pins, reconstructs
the expected source inventory and compares the complete artifact. The returned
canonical scope report is bound to the current context. Missing or extra tools,
substituted executables and modified source or artifact bytes fail closed. The
protected verifier host must separately authenticate the report and the verifier
implementation; the scope report does not establish that a build or any other
control actually ran. A pinned interpreter alone does not prove invocation or
script identity. This operation does not authenticate the retrieval of published
bytes.

The repeat-build verifier requires a separately owner-pinned invocation plan.
The plan binds the authorized build driver, exact executable locations, ordered
arguments, explicit nonsecret environment, execution budget, owner policy and
verifier registry. Before launching the driver, the verifier independently
checks the pristine source and every declared executable. A successful exit
alone is insufficient: all executable pins and tracked source files are
rechecked, and the complete generated artifact must equal the previously
captured output. The report binds the plan and run context and preserves the
bounded raw output. Missing output, altered arguments or environment, failed
execution, changed source and altered generated bytes cannot succeed.

The protected host remains responsible for isolated clean materialization,
driver and dependency integrity (including interpreter scripts, transitives,
runtime configuration and all child processes), and independent authorization
and authentication of the plan and report. This is a repeat-build proof only;
it does not authenticate the first build, certify other controls or publish
the artifact. The bounded process executor is not an isolation boundary.

The dependency verifier (unreleased) is a separate control. A context-bound
invocation plan pins the independently authorized interpreter, driver script,
configuration, toolchain manifest and lock, and a fresh evidence directory
outside the examined checkout. The owner determines the concrete package
manager and approves its driver. The current report contract supports npm,
not every possible non-PHP package manager. Its protected driver must perform
the locked install without lifecycle scripts, independently audit the project
and tooling, generate schema-valid CycloneDX and check the complete lock graph
and scopes. The orchestrator verifies the exact authorized inputs before and
after execution, checks the completed exit, refuses ambiguous report encoding,
and binds both inventory roles, audits and raw and scoped SBOM bytes to the
current context. The report is not self-authenticating: its semantic adequacy,
dependency closure, verifier host isolation and owner authentication remain
independent obligations. No Composer invariant is relaxed to represent npm's
multiple versions or install paths.

The npm reference driver is bundled as inert, allowlisted resources; the PHP
launcher does not install or execute Node. The protected owner host extracts
the exact bytes from the verified DevKit artifact or checks out the admitted
source revision, authenticates the separately locked producer and its whole
installed executable closure, and pins both the plan and all helper files
outside the examined checkout. The input preflight denies unsupported registry
specifiers, non-registry sources, links and root workspaces before either
locked install. Both installs remain script-disabled. The post-install
verification still checks the complete dependency graph and scoped SBOM; a
preflight pass cannot establish any dependency or publication admission.

The content and examples review runner (unreleased) accepts a separately
owner-enrolled invocation for exactly one of these controls. Its digest
includes the full run context, not merely the owner and verifier identifier.
It rechecks the tracked source, full built artifact and every executable pin
both before and after the bounded execution. Changed input, swapped control
or run context, nonzero exit, timeout and missing receipt are rejected.
The raw receipt is intentionally not a passing control record: the owner
must assess the authorized executable closure, independently reviewed scope,
pinned cross-repository references, executed examples, visible fragment
reasons and manual semantic findings before issuing a control outcome.
The runner does not authenticate a reviewer or claim that a nonempty receipt
covers every published claim. It is not a sandbox.

The same bounded review runner records owner-enrolled security, browser and
pre-promotion publication checks without replacing semantic security review,
actual browser coverage or verification of release provenance. It does not
reinterpret a successful process as a passing control. The post-promotion
verifier independently compares the complete retrieved file inventory with the
admitted output. It requires the exact authenticated pre-promotion record-set
digest and all passing outcomes, a separate current acquisition receipt and
the owner-pinned tool set. The receipt binds the candidate, prior set, artifact
and acquisition digest. Missing or altered receipt bytes, replay from another
run, non-passing controls, candidate-local output, aliases and any changed,
missing or extra published file fail closed. The independent host remains
responsible for authenticated retrieval of the actual published artifact and
the scope and semantic adequacy of the acquisition receipt. A local copy
cannot establish that publication occurred; this is a verification primitive,
not the final admission orchestrator.

The admission gate composes the independent pre-promotion records under a
protected owner-supplied expected set digest and a separately authenticated
applicability document. Applicability records state the reason for a requirement
without a subject; they cannot make any mandatory control not applicable.
Before issuing readiness, the gate verifies each raw report against the
authenticated record digest, checks the report's context, control, terminal
exit, subject and pre-promotion phase, and rechecks the tools, tracked source
and exact output. Invalid, missing, duplicate or inconsistent evidence is
denied; failed controls are rejected and blocked or not-run controls are
incomplete. The post-promotion decision re-evaluates readiness against the
independent prior decision digest, recomputes the retrieved inventory and
requires a separately authenticated publication record matching the actual
post-promotion report exactly. The gate never performs promotion, enrolls
an owner or independently interprets all semantic findings. It cannot replace
the host's examination and authorization of the actual tool closure,
applicability, provenance, security and content findings, or retrieval.
Fixture tests demonstrate composition and denial, not hosted admission.

## Consequences

PHP project discovery, quality and security checks are unchanged. No portal
admission may pass until every applicable control has independent evidence
and the same artifact is verified after publication.

### Protected-host scope evidence production (unreleased)

`kcode --no-docker evidence portal-scope-report <host-request-file> <trusted-sha256>`
produces only the canonical scope report before any control records exist. The
request is independently authenticated and contains, in order, the fields
`schema_version`, `repository`, `pristine`, `built`, `revision`, `tree`,
`run_id`, `policy_sha256`, `registry_sha256` and `tools` with the same
meanings defined below. Extra keys and admission-only documents are not
accepted as request fields. The host supplies the sibling policy and registry.
The adapter verifies the pinned tool set, pristine source, unchanged tracked
source in the build checkout and complete output bytes. Its emitted report
contains the newly measured context and artifact digests. A different artifact
therefore yields a different context, not an approval of the substitute.

The protected owner host separately reviews and authenticates the generated
report before enrolling a scope record. Exit 0 denotes successful measurement
only, not readiness, the authority of the host, or completed publication.
Invalid input exits 2 without a report. No admission record is created by the
command.

### Protected-host repeat build evidence production (unreleased)

`kcode --no-docker evidence portal-build-report <host-request-file> <trusted-sha256>`
uses the scope request fields followed in order by `repeat` (third pristine
canonical checkout), `context_sha256` (independently measured scope context),
`verifier`, `arguments` (string list), `environment` (string object), integer
`timeout_ms` and `output_bytes`, and `plan_sha256`. The repeat checkout must
be disjoint from the pristine source, completed build and protected evidence
directory. It may not contain an existing build output or untracked inputs.
All three checkouts must match the authenticated revision and tree. The
independently pinned build plan selects the bounded driver invocation.
The repeat output must exactly match the original artifact inventory; the
original source and output are checked again after the repeat. Exit 0 is
a matching raw build receipt, not approval of the host, driver closure,
security, or publication. The host must independently provide isolation
and review the raw receipt before authenticating it.

### Protected-host dependency evidence production (unreleased)

`kcode --no-docker evidence portal-dependency-report <host-request-file> <trusted-sha256>`
uses the scope request fields followed in order by `dependency_checkout`,
`verifier`, `driver`, `driver_sha256`, `configuration`,
`configuration_sha256`, `evidence_directory`,
`toolchain_manifest_sha256`, `toolchain_lock_sha256`, `environment`
(string object), integer `timeout_ms` and `output_bytes`, and `plan_sha256`.
The dependency checkout must be a third pristine checkout, disjoint from the
other checkouts and the request directory. The driver, configuration and
fresh evidence directory must be outside the three checkouts. The owner pins
the entire execution plan, including the context digest. The executable
closure, network and filesystem isolation remain protected host prerequisites.
The adapter verifies the independently produced audit and dependency inventory
artifacts and rechecks the original source and build output. Exit 0 returns
only a raw receipt; it does not authenticate the owner or pass a control on
its own. See the [npm dependency driver](../../resources/security/portal-npm/README.md)
for the narrowly supported profile.

### Protected-host review evidence production (unreleased)

`kcode --no-docker evidence portal-review-report <host-request-file> <trusted-sha256>`
uses the scope request fields followed in order by `control`, `verifier`,
`arguments` (string list), `environment` (string object), integer
`timeout_ms` and `output_bytes`, and `plan_sha256`. Applicable review controls
are content, examples, security, browser and pre-promotion publication.
The owner independently pins the exact plan and context before execution.
The protected host supplies the authenticated request and independently
reviewed verifier and runtime closure; no credentials belong in the plan.
The bounded executor is not a sandbox. The host remains responsible for
isolation and exclusive access. Source, output and tool identity are checked
before and after execution. Exit 0 records completed execution, not semantic
correctness, coverage, a passing control outcome or completed publication.
The owner must separately review and authenticate the raw receipt.

### Protected-host pre-promotion invocation (unreleased)

`kcode --no-docker evidence portal-prepare <host-request-file> <trusted-sha256>`
recomputes the pre-promotion decision without loading a candidate Composer
project or PHP configuration. The authenticated host provides two distinct,
canonical checkouts at the same exact revision and tree: pristine inputs and
the completed build. The request and all evidence must be outside both
checkouts. The host supplies the request digest from its protected channel,
not by hashing candidate-supplied instructions. The command does not execute
the build or review, make deployment calls, or establish owner authentication.

The canonical JSON request has the following keys in order (all identity
values are strings, except the two string maps):

| Field | Meaning |
| --- | --- |
| `schema_version` | `1.0` |
| `repository` | Authenticated repository identity |
| `pristine` | Canonical pristine checkout path |
| `built` | Canonical completed-build checkout path |
| `revision` | Exact candidate commit |
| `tree` | Exact candidate Git tree |
| `run_id` | Current 32-character hexadecimal run identity |
| `policy_sha256` | Authenticated digest of sibling `policy.json` |
| `registry_sha256` | Authenticated digest of sibling `registry.json` |
| `applicability_sha256` | Authenticated digest of sibling `applicability.json` |
| `expected_set_sha256` | Authenticated expected control-set digest |
| `tools` | Exact policy tool IDs mapped to canonical executable paths |
| `records` | Every expected control ID mapped to its independently authenticated record digest |

The host supplies sibling `<control>.record.json` and `<control>.report.json`
for each enrolled control. No aliases, missing records, substituted subjects,
changed tracked input or changed output are accepted. Documents and reports
have bounded sizes. The caller must isolate these files and tool closures from
candidate writes and processes; path and hash checks do not provide an
operating-system sandbox. JSON output distinguishes `ready-for-promotion`
(exit 0), `rejected` or `incomplete` (exit 1) and invalid/unverified evidence
(exit 2, no decision). Exit 0 is not publication verification or runtime
component conformance. Post-promotion acquisition and verification are
separate obligations.

### Protected-host post-promotion invocation (unreleased)

`kcode --no-docker evidence portal-publication-report <host-request-file> <trusted-sha256>`
uses the pre-promotion request followed by the first three fields below, without
a publication record. It recomputes the pinned readiness decision and compares
the complete independently acquired output to the admitted inventory. It emits
only the post-promotion raw report (exit 0), or no report on invalid evidence
(exit 2). An independent owner-authorized reviewer must authenticate the record
before invoking completion; report production is not an admission verdict.

`kcode --no-docker evidence portal-complete <host-request-file> <trusted-sha256>`
requires the same canonical request fields, followed in order by:

| Field | Meaning |
| --- | --- |
| `prior_decision_sha256` | Independently authenticated readiness decision digest |
| `published` | Canonical directory containing independently acquired publication bytes |
| `acquisition_sha256` | Authenticated digest of sibling `acquisition.receipt` |
| `publication_record_sha256` | Authenticated digest of sibling `publication.post.record.json` |

The host supplies the separate `publication.post.report.json`; its digest and
subject must match the authenticated post-promotion record. The acquired
directory cannot overlap the pristine checkout, build checkout or protected
request directory. Readiness is recomputed, not accepted from a cached result.
The acquired inventory must exactly match the admitted output inventory.
Exit 0 denotes `publication-verified`; exit 1 denotes `rejected` or
`incomplete`; exit 2 denotes invalid or unverified host evidence and emits no
decision. A protected host must independently acquire and authenticate actual
published bytes; this command does not deploy or retrieve them.
