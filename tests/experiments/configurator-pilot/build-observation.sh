#!/usr/bin/env bash
# Turns the receipt of one oracle run into an observation of schema 0.1. It never runs the candidate.
# A run is `observed` only when every check passed and `disproven` only when a check failed; a timeout, a
# crash, output on stderr or a receipt of another shape is `unknown`, never a counterexample.
set -euo pipefail
if [ "$#" -ne 7 ]; then
    echo "Usage: $0 <receipt.json> <stderr-file> <exit-code> <revision> <composer.lock> <image-sha256> <run-id>" >&2
    exit 2
fi
receipt=$1 stderr=$2 code=$3 revision=$4 lock=$5 environment=$6 run=$7
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
test -f "$receipt" && test ! -L "$receipt"
sha() { sha256sum "$1" | cut -d' ' -f1; }

passed=null
if [ ! -s "$stderr" ] && [ "$(wc -c < "$receipt")" -le 4096 ]; then
    passed="$(jq -s '
        ["input.scalar-reference-detached", "input.array-reference-detached", "input.object-detached",
         "input.nested-object-detached", "input.date-detached", "output.get.detached",
         "output.get-section.detached", "output.getArray.detached", "output.all.detached",
         "output.date.detached"] as $names
        | if length == 1 and (.[0] | type == "object" and keys == ["checks", "componentRequirement", "passed"]
              and .componentRequirement == "KC-CFG-SEALED-ALIASES-01"
              and (.checks | type == "object" and keys == ($names | sort) and all(.[]; type == "boolean"))
              and .passed == (.checks | all(.[]; .)))
          then .[0].passed else null end' "$receipt" 2>/dev/null)" || passed=null
fi
case "$code:$passed" in
    0:true) outcome=completed observation=observed ;;
    1:false) outcome=completed observation=disproven ;;
    124:*) outcome=timeout observation=unknown ;;
    *) outcome=error observation=unknown ;;
esac

jq -n --arg revision "$revision" --arg catalog "$(sha "$here/component-catalog.json")" --arg lock "$(sha "$lock")" \
    --arg verifier "$(sha "$here/sealed-snapshot.php")" --arg run "$run" --arg outcome "$outcome" \
    --arg environment "$environment" --arg observation "$observation" --arg receipt "$(sha "$receipt")" '{
        schemaVersion: "0.1",
        requirementId: "KC-CFG-SEALED-ALIASES-01",
        subject: {repository: "KaririCode-PHP/configurator", revision: $revision, catalogSha256: $catalog, lockSha256: $lock},
        verifier: {id: "configurator-sealed-snapshot-2", sha256: $verifier},
        execution: {runId: $run, outcome: $outcome, environmentSha256: $environment},
        observation: $observation,
        artifacts: [{name: "receipt.json", sha256: $receipt}]
    }'
