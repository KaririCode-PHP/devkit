#!/usr/bin/env bash
# Fixture tests for the exact read-only verification used by Release.
set -euo pipefail
verify="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)/verify-release-promotion.sh"
tmp=$(mktemp -d)
trap 'rm -r "$tmp"' EXIT
cd "$tmp"
repo=KaririCode-PHP/devkit revision=0123456789abcdef0123456789abcdef01234567 version=1.11.0
mkdir assets
printf 'the admitted PHAR' > assets/kcode.phar
(cd assets && sha256sum kcode.phar > kcode.phar.sha256)
cp assets/kcode.phar original.phar
printf 'fixture bundle' > assets/kcode.phar.sigstore.json
printf '{"bomFormat":"CycloneDX","specVersion":"1.5","metadata":{"component":{"version":"%s"}},"components":[{}]}\n' "$version" > assets/kcode.cdx.json
digest() { sha256sum "$1" | cut -d' ' -f1; }
jq -n --arg sha "$revision" --arg repo "$repo" --arg version "$version" \
    --arg phar "$(digest assets/kcode.phar)" --arg bundle "$(digest assets/kcode.phar.sigstore.json)" \
    --arg sbom "$(digest assets/kcode.cdx.json)" --argjson bytes "$(wc -c < assets/kcode.phar)" '
    {
        schema_version:"1.0", result:"admitted",
        artifact:{name:"kcode.phar",sha256:$phar,bytes:$bytes},
        expected:{repository:$repo,revision:$sha,ref:"refs/heads/main",workflow:".github/workflows/ci.yml"},
        provenance:{bundle_sha256:$bundle,attested:{revision:$sha,ref:"refs/heads/main",
            signer:("https://github.com/" + $repo + "/.github/workflows/ci.yml@refs/heads/main"),
            run:("https://github.com/" + $repo + "/actions/runs/123/attempts/1")}},
        inventory:{sbom_sha256:$sbom,subject:{version:$version}},
        evidence:{blocking:0},
        controls:([["artifact-integrity","passed"],["provenance","passed"],["security-scan","passed"],
            ["dependency-inventory","passed"],["license-review","reported"]] | map({id:.[0],status:.[1]}))
    }' > admission.json

check() { bash "$verify" assets "$1" "$repo" "$revision" "$version" 123 "${2:-1}"; }
reject() {
    if check "$@" 2>/dev/null; then
        echo "Unexpected promotion: $*" >&2
        exit 1
    fi
}
check admission.json
reject admission.json 2
reject absent.json
for change in '.result = "incomplete"' '.expected.revision = ("0" * 40)' '.controls[2].status = "incomplete"'; do
    jq "$change" admission.json > changed.json
    reject changed.json
done

# Same revision and file length, with a valid checksum for different PHAR bytes.
printf 'the replaced PHAR' > assets/kcode.phar
test "$(wc -c < assets/kcode.phar)" -eq "$(wc -c < original.phar)"
(cd assets && sha256sum kcode.phar > kcode.phar.sha256)
reject admission.json
cp original.phar assets/kcode.phar
(cd assets && sha256sum kcode.phar > kcode.phar.sha256)
printf ' ' >> assets/kcode.cdx.json
reject admission.json
echo 'Release promotion: 1 accepted and 7 denied cases passed.'
