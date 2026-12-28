# Independent ecosystem G6 proof pilot (proposed, not admitted)

This single temporary DevKit owner-control branch is not a consumer
candidate and must not be merged. It reuses reviewed Serializer #20 at
`a24b42f63950b8e52859a09f50951380fadd6297`, preserving the tool pins,
provenance verifier, evidence recomputation and fail-closed execution.
The owner-approved shared scope (61 projects) plus Serializer’s separately approved pilot is enforced by repository and
PR number; the immutable candidate list `candidates.json` pins each exact
revision, tree and Git archive digest. Manifest SHA-256:

`fc4d7598a7e847455b8fec85ab33537f73bf38af0988fab958e8c9b4526352a7`

The 61 shared projects use the same six-provider pins, explicit direct
Composer transport (schema 1.1), and medium policy. Serializer retains its
separately approved, byte-identical schema 1.0 direct configuration,
SHA-256 `6e011efb01895c46333cad840124ddb5e1cf04379b54b3f3c28ce5f37d9dea03`, selected only for Serializer. All provider pins and
severity policy remain identical; no approval is transferred. The owner-approved
local configurations vary only in executable paths. The common hosted
configuration relocates them to the independently provisioned canonical
owner paths. It changes no provider version, executable digest, required
provider, timeout, output bound, severity or transport.

Relocated configuration SHA-256 (owner approved on 2026-12-27):

`b703af954518c72d69eab9cf33c8060a2964c374592fc427b7d09c12248dc71d`

Policy SHA-256 (unchanged):

`7ea49710bc6e7d638b83fec1c08efb065a69e2e5865c3d37f87d8bfd4528dbf2`

Read-only permissions, one fresh GitHub-hosted runner per exact candidate (11 exact candidates),
max 4 concurrent, no fail-fast, no publication, signing or write privilege.
Each candidate uses no user credential, no ambient proxy inheritance, no
automatic fallback, no new exclusions or suppressions. The workflow scans
before running separate tests to avoid generated cache findings. All six
providers must complete with no blocking result, independent canonical
evidence verification must pass, and secret scan, self-test and the
fail-closed group must pass. A failed or incomplete proof remains visible.
Each job's artifact names the repository, PR and revision. A subsequent
candidate revision invalidates that proof for admission and needs updated
manifest pins, hash and a new run; never use stale evidence.

Existing DevKit Composer Owner Transport Proof has no workflow_dispatch
event or candidate input, and scans benign reference locks rather than
component locks. This proposal does not modify its semantics. The strict
owner control source is separate from scanned project source, and is not
installed in each component. It provides exact isolated G6 execution, not
full G1–G6, publication or admission authorization.

The owner has approved the exact relocated digest, the shared policy and, separately, the Serializer policy. On 2026-12-28 the
owner extended the unchanged shared configuration and policy from 12 projects to the 61 libraries of the ecosystem.
Each execution covers only the exact candidates of `candidates.json`. Workflow-authorized access is required to execute this source.
