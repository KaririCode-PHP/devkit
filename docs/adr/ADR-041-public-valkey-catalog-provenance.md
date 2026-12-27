# ADR-041: Classify Exact Verified Public Valkey Catalog Provenance

**Status:** Maintainer-approved decision, implementation candidate.

## Context

The complete G6 scan of Redis PR #9 at
`cb374b4d12c95ac69bf3dd1e87e5a1a2538f13c8` reported exactly three
`generic-api-key` findings. Both isolated Composer audits and the other
providers completed with zero findings. The three values are not credentials.

The official [Valkey 9.2.2 tag](https://github.com/valkey-io/valkey/tree/9.2.2)
resolves to Git revision `c949477343c6fcdd984530d905f8b73f35951da8`.
Independently obtaining the archive of that immutable revision and applying
the Redis catalog generator's documented digest algorithm to the 451
lexically sorted `src/commands/*.json` files reproduces
`4d2aa485a5fa11c40f6486298e6de5c159f773fdee21aea40727cc40c1c3f518`.
The algorithm hashes each file and then hashes the newline-joined relative
filename and file digest pairs. These are verified public provenance
identifiers, not a value assumed safe by its shape.

## Decision

Only the default Gitleaks `generic-api-key` rule, in the
`kariricode/redis` project, classifies these exact public identifiers when
the entire line is the exact assignment in one of the two known source
paths. This is not a permissive key-name, entropy, path, or digest-pattern
rule. The raw report, log and exit status are validated first, and every
finding is normalized before classification. Classification requires the
exact reported line number and columns in a bounded, canonical, non-symlink
file whose full SHA-256 matches the audited Redis revision. The complete
project composer.json is likewise fixed by SHA-256; a copied project name
is not enough. A moved, duplicate or changed line, or any neighboring
change in either file, invalidates the corresponding proof.
The rest of both files and all other rules are scanned normally; the scanner
configuration itself is unchanged. The finding stays in the normalized
report with its original rule, occurrence and provider identity; only
verified public facts receive category other, informational severity and
high classification confidence. The decision therefore retains the raw
finding count with an explicit informational disposition. The admitted
PHAR must carry the exact hash-pinned public provenance record; a missing
or changed resource cannot authorize classification.

Any missing or invalid project identity, different value, additional
content, path, or rule does not qualify. New upstream pins require fresh
independent verification and a maintainer decision; no project can extend
the classifier.

## Consequences

The existing fail-closed report and log verification, scanner version,
provider identities, policy threshold and required provider set remain
unchanged. A general ignore mechanism or a source rewrite merely to conceal
these values is rejected. The real scanner regression demonstrates
that changed pins, an adjacent credential, the same value in a different
location and another project's copy remain findings.

References: Specification §23.5, §24.1, §24.2; ADR-032; Redis ADR-006.
