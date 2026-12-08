# ADR-018: Canonical security evidence and independent verification

Status: Proposed; initial implementation candidate. Date: 2026-12-08.

## Decision

Bind a scan scope to a declared Git revision, source digest, dirty-state flag, run identifier, normalized owner configuration digest and policy digest. Generate a deterministic evidence envelope from normalized reports and a recomputed policy decision. Keep report and finding multiplicity, sort canonical records, and require an independently supplied expected digest and context to verify. Decode, restore validated records, recompute the policy and reconstruct canonical bytes; reject any mismatch, including duplicate properties or noncanonical formatting. A valid envelope may contain a failed policy decision.

## Boundaries

Digests do not authenticate publishers or prove that a scan ran. The trusted caller must obtain the source identity, expected digest, policy, configuration and fresh run identifier independently, and must authenticate report production. Dirty state is explicit but not automatically forbidden by this policy. No raw output, raw-report digest, signature, timestamp, advisory database identity, Git inspection, source hashing, replay store or CLI is introduced. The current scope and digest checks cannot prevent an attacker with control of the trusted inputs from forging all evidence. Use a protected external anchor; never accept a digest only because it accompanies the same untrusted document. See [SPEC-011](../spec/SPEC-011-security-evidence.md).
