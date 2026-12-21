#!/usr/bin/env bash
# Read-only check of the exact artifacts retrieved from the successful main CI run.
set -euo pipefail

if [ "$#" -ne 7 ]; then
    echo 'Usage: verify-release-promotion.sh ASSETS REPORT REPOSITORY REVISION VERSION RUN_ID ATTEMPT' >&2
    exit 2
fi
assets=$1 report=$2 repository=$3 revision=$4 version=$5 run=$6 attempt=$7
[[ "$revision" =~ ^[0-9a-f]{40}$ && "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]
[[ "$run" =~ ^[1-9][0-9]*$ && "$attempt" =~ ^[1-9][0-9]*$ ]]
digest() { sha256sum "$1" | cut -d' ' -f1; }
for file in "$assets"/{kcode.phar,kcode.phar.sha256,kcode.phar.sigstore.json,kcode.cdx.json} "$report"; do
    test -f "$file" && test ! -L "$file" || exit 1
done

phar=$(digest "$assets/kcode.phar")
sbom=$(digest "$assets/kcode.cdx.json")
bundle=$(digest "$assets/kcode.phar.sigstore.json")
bytes=$(wc -c < "$assets/kcode.phar")
printf '%s  kcode.phar\n' "$phar" | cmp -s - "$assets/kcode.phar.sha256"
jq -e --arg version "$version" '
    .bomFormat == "CycloneDX" and .specVersion == "1.5"
    and .metadata.component.version == $version and (.components | length) > 0
' "$assets/kcode.cdx.json" >/dev/null
jq -e --arg repository "$repository" --arg revision "$revision" --arg version "$version" \
    --arg run "https://github.com/$repository/actions/runs/$run/attempts/$attempt" \
    --arg phar "$phar" --arg sbom "$sbom" --arg bundle "$bundle" --argjson bytes "$bytes" '
    .schema_version == "1.0" and .result == "admitted"
    and .artifact == {name:"kcode.phar", sha256:$phar, bytes:$bytes}
    and .expected == {repository:$repository, revision:$revision, ref:"refs/heads/main", workflow:".github/workflows/ci.yml"}
    and .provenance.bundle_sha256 == $bundle
    and .provenance.attested == {revision:$revision, ref:"refs/heads/main",
        signer:("https://github.com/" + $repository + "/.github/workflows/ci.yml@refs/heads/main"), run:$run}
    and .inventory.sbom_sha256 == $sbom and .inventory.subject.version == $version
    and .evidence.blocking == 0
    and [.controls[] | [.id, .status]] == [
        ["artifact-integrity","passed"],["provenance","passed"],["security-scan","passed"],
        ["dependency-inventory","passed"],["license-review","reported"]
    ]
' "$report" >/dev/null
