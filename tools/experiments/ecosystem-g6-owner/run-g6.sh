#!/usr/bin/env bash
# Execute the approved six-provider policy in a fresh, trusted, pinned checkout.
set -euo pipefail
umask 077
base=/tmp/kariricode-g6-owner
control="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
[[ $# == 7 ]]
project=$(realpath -- "$1")
revision=$2
expected_tree=$3
expected_source=$4
config_sha=$5
policy_sha=$6
repository=$7
[[ "$revision" =~ ^[0-9a-f]{40}$ && "$expected_tree" =~ ^[0-9a-f]{40}$ && "$expected_source" =~ ^[0-9a-f]{64}$ ]]
bash "$control/config-for-repository.sh" "$repository" "$config_sha" >/dev/null
[[ "$policy_sha" == 7ea49710bc6e7d638b83fec1c08efb065a69e2e5865c3d37f87d8bfd4528dbf2 ]]
[[ "$(realpath "$base")" == "$base" && "$(stat -c %u "$base")" == "$(id -u)" && "$(stat -c %a "$base")" == 700 ]]
[[ "$project/" != "$base/"* && "$base/" != "$project/"* ]]
check() { printf '%s  %s\n' "$1" "$2" | sha256sum --check --strict; }
check "$config_sha" "$base/security-config.json"
check "$policy_sha" "$base/security-policy.json"
kcode=$(realpath "$(command -v kcode)")
check 27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a "$kcode"
# PHP's phar:// wrapper rejects the installer's extensionless executable
# when opening an internal file. Verify an identical protected PHAR copy.
verification_phar="$base/tools/kcode.phar"
install -m 0700 -- "$kcode" "$verification_phar"
check 27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a "$verification_phar"
cd "$project"
remote=$(git remote get-url origin)
[[ "$remote" == "https://github.com/$repository" || "$remote" == "https://github.com/$repository.git" ]]
[[ "$(git rev-parse HEAD)" == "$revision" && "$(git rev-parse HEAD^{tree})" == "$expected_tree" ]]
[[ -z "$(git status --porcelain --untracked-files=all)" ]]
# The project must start clean, with no ignored artifacts from earlier scans.
[[ -z "$(git clean -ndx)" ]]
sha_before=$(git archive --format=tar HEAD | sha256sum | cut -d' ' -f1)
[[ "$sha_before" == "$expected_source" ]]
printf 'revision=%s\ntree=%s\nsource_sha256=%s\n' "$revision" "$expected_tree" "$sha_before" > "$base/receipts/source.txt"
php "$base/tools/composer.phar" install --no-interaction --no-progress --prefer-dist --no-scripts --no-plugins
php "$kcode" --no-docker init
[[ -z "$(git status --porcelain --untracked-files=all)" ]]
[[ "$(git archive --format=tar HEAD | sha256sum | cut -d' ' -f1)" == "$sha_before" ]]
sha256sum composer.lock devkit.lock .kcode/composer.lock >"$base/receipts/locks.sha256"
php "$kcode" --version > "$base/receipts/devkit-version.txt"
# Do not treat a partial or failed scan as a pass. All reports go outside source.
scan=0
php "$kcode" --no-docker security:scan \
    --config="$base/security-config.json" --config-sha256="$config_sha" \
    --policy="$base/security-policy.json" --policy-sha256="$policy_sha" \
    --revision="$revision" --source-sha256="$sha_before" --state=clean \
    --json="$base/receipts/security-evidence.json" --sarif="$base/receipts/security.sarif" \
    | tee "$base/receipts/security-scan.log" || scan=$?
printf '%s\n' "$scan" > "$base/receipts/security-scan.exit"
verify=2
if [[ -f "$base/receipts/security-evidence.json" ]]; then
    digest=$(awk '/^Evidence SHA-256: [0-9a-f]+$/ {print $3}' "$base/receipts/security-scan.log")
    if [[ "$digest" =~ ^[0-9a-f]{64}$ ]]; then
        printf '%s\n' "$digest" > "$base/receipts/scan-receipt.sha256"
        verify=0
        php "$control/verify-evidence.php" "$verification_phar" "$base/receipts/security-evidence.json" "$digest" \
            "$base/security-config.json" "$config_sha" "$base/security-policy.json" "$policy_sha" \
            "$revision" "$sha_before" > "$base/receipts/verified-decision.json" || verify=$?
    fi
fi
printf '%s\n' "$verify" > "$base/receipts/verify.exit"
cp "$base/security-config.json" "$base/security-policy.json" "$base/receipts/"
# Separate controls, evaluated after the unified scan so test artifacts cannot be mistaken for source.
secret=0
php "$kcode" --no-docker secret:scan | tee "$base/receipts/secret-scan.log" || secret=$?
printf '%s\n' "$secret" > "$base/receipts/secret-scan.exit"
secret_selftest=0
php "$kcode" --no-docker secret:scan --self-test | tee "$base/receipts/secret-selftest.log" || secret_selftest=$?
printf '%s\n' "$secret_selftest" > "$base/receipts/secret-selftest.exit"
failclosed=0
php "$kcode" --no-docker test --group=fail-closed | tee "$base/receipts/fail-closed.log" || failclosed=$?
printf '%s\n' "$failclosed" > "$base/receipts/fail-closed.exit"
[[ -z "$(git status --porcelain --untracked-files=all)" ]]
[[ "$(git archive --format=tar HEAD | sha256sum | cut -d' ' -f1)" == "$sha_before" ]]
(
    cd "$base/receipts"
    find . -maxdepth 1 -type f ! -name SHA256SUMS -print0 | sort -z | xargs -0 sha256sum > SHA256SUMS
)
(( scan == 0 && verify == 0 && secret == 0 && secret_selftest == 0 && failclosed == 0 ))
