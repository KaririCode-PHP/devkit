# SPEC-015: Protected foundation controls

Version: draft 0.1. Linux trusted host; independently protected directories, owner-approved tools and trusted adapter code are prerequisites.

## Source measurement

ProtectedSourceMeasurement measures the complete exported tree, not the root directory metadata or a Git commit. Reject .git entries, symlinks, special files, unreadable files and noncanonical root paths. Record relative path bytes as p-prefixed hexadecimal, file or directory type, entry mode, and SHA-256 of regular file contents. Sort by encoded path and hash the newline-separated records prefixed with kcode-source-v1 and a newline. Limits: 50000 entries, depth 32, 16 MiB per file and 256 MiB total file bytes. Compare selected file metadata before and after reading. No exclusions or traversal of symbolic links. The caller must ensure exclusive access to a protected, stable export; metadata comparisons do not prevent a same-user or concurrent adversary from swapping entries. Root mode, timestamps, ownership, ACLs and extended attributes are not included.

SecurityOrchestrator.runMeasured requires an independently expected source digest, measures before and after execution, and rejects mismatch rather than returning an approval. This does not prove the tree remained unchanged between measurements or authenticate the caller-declared revision/dirty flag. Existing run remains an explicitly caller-measured API. No live checkout inspection, Git configuration execution or untrusted target admission is introduced.

## Offline provisioning

ProtectedToolStore accepts one already acquired regular file of up to 64 MiB, a trusted expected SHA-256 and a canonical private mode-0700 installation root. No download, archive extraction, implicit installation or PATH resolution. Copy approved bytes to an exclusive staging file, set mode 0500, reverify, publish via same-filesystem link without overwriting any destination, and verify the published path. Existing matching admitted bytes may be reused. Failed staging is removed on ordinary exceptions; crash recovery, fsync durability, ownership/ACL/parent-directory assurance, interpreter/library identity and publisher authentication remain external or outstanding. Trusted installer and executor must share the protected storage assumption; do not use with a hostile concurrent writer.

## Signed evidence and single consumption

EvidenceSignature uses optional ext-sodium Ed25519 detached signatures over the domain prefix kcode-security-evidence-v1 followed by a NUL byte and the exact envelope bytes. Keys are binary; signature is 128 lowercase hexadecimal characters. A missing crypto extension, wrong key, malformed signature or changed bytes fails closed. Verify against an independently trusted public key, then use SecurityEvidence.verify with independently expected context, and only then consume an expected run ID using EvidenceReplayGuard in a private mode-0700 persistent local directory. The exclusive marker rejects a second consumption and filesystem errors; never delete markers while replays are possible. Signature validity is not policy approval, publisher identity, or proof of scan coverage. No key lifecycle, identity certificate, remote attestation, distributed replay ledger or crash durability is claimed.

## Acceptance

Run php tests/security-closure.php (Linux, PHP 8.4+, ext-sodium) in addition to the two existing preflights. 30 explicit local checks passed with real subprocesses, synthetic adapters and ephemeral signing keys; the other preflights passed 24 and 28 checks in the same invocation sequence. Production APIs do not depend on Composer. Full exact-revision CI and review still required. Process-tree containment, external cancellation, OS quotas, safe untrusted inspection, real adapter mapping and CLI/PHAR integration of the new API, authenticated anchor distribution, Git identity and repository policy remain open. Do not weaken acceptance criteria to declare P0 complete.
