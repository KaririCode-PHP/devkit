#!/usr/bin/env bash
# Owner-controlled files, outside the scanned project. No project input is executed here.
set -euo pipefail
umask 077
base=/tmp/kariricode-g6-owner
control="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
[[ $(uname -s) == Linux && $(uname -m) == x86_64 ]]
[[ $# == 3 ]]
config_file=$(bash "$control/config-for-repository.sh" "$3" "$1")
[[ "${2:-}" == 7ea49710bc6e7d638b83fec1c08efb065a69e2e5865c3d37f87d8bfd4528dbf2 ]]
check() { printf '%s  %s\n' "$1" "$2" | sha256sum --check --strict; }
check "$1" "$control/$config_file"
check "$2" "$control/security-policy.json"
check 0f6a39d3ae2bc1d5011b662bf9800592ac0fa94ef38f81ff4dec229c4062b538 "$control/psalm/composer.json"
check 5a44e752f8b44a3f86e2fefe452bf31daa496ce29900e99b856e9c0b768f4434 "$control/psalm/composer.lock"
# Never overwrite or reuse an existing owner directory; allow a fresh isolated run.
mkdir -m 0700 -- "$base"
[[ "$(realpath "$base")" == "$base" ]]
mkdir "$base/tools" "$base/receipts"
cp "$control/$config_file" "$base/security-config.json"
cp "$control/security-policy.json" "$base/"
fetch() { curl --disable --proto '=https' --tlsv1.2 --fail --silent --show-error --location --retry 3 --connect-timeout 10 --max-time 180 --output "$2" "$1"; }
cd "$base/tools"
fetch https://getcomposer.org/download/2.11.4/composer.phar composer.phar
check 564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de composer.phar
chmod 0700 composer.phar
fetch https://github.com/gitleaks/gitleaks/releases/download/v8.30.1/gitleaks_8.30.1_linux_x64.tar.gz gitleaks.tar.gz
check 551f6fc83ea457d62a0d98237cbad105af8d557003051f41f3e7ca7b3f2470eb gitleaks.tar.gz
tar -xzf gitleaks.tar.gz -- gitleaks
check 88f91962aa2f93ac6ab281d553b9e125f5197bbbce38f9f2437f7299c32e5509 gitleaks
chmod 0700 gitleaks
for asset in opengrep_linux_x86 opengrep_linux_x86.cert opengrep_linux_x86.sig; do
    fetch "https://github.com/opengrep/opengrep/releases/download/v2.2.0/$asset" "$asset"
done
fetch https://github.com/sigstore/cosign/releases/download/v2.6.1/cosign-linux-amd64 cosign
check c5c4eaa125fb86348107e90faedee4fb8dfcd69b02eede3d035a7dd798e73a74 opengrep_linux_x86
check 04b9c573ec8313da16029345b4e2fc666e29b95e54044a376fb412b97fd84f6e opengrep_linux_x86.cert
check cde66dcf1840eb1718155f726dee61b3d012fedc9aaead74f4c20878807cf6fa opengrep_linux_x86.sig
check 064954c5d8c7e3b28188eee5b1727b31c411550bc5fefd41aa672d3c761d103a cosign
chmod 0700 cosign opengrep_linux_x86
./cosign verify-blob --cert opengrep_linux_x86.cert --signature opengrep_linux_x86.sig \
    --certificate-identity 'https://github.com/opengrep/opengrep/.github/workflows/rolling-release.yml@refs/heads/main' \
    --certificate-oidc-issuer https://token.actions.githubusercontent.com opengrep_linux_x86 \
    > "$base/receipts/opengrep-provenance.log" 2>&1
mv -- opengrep_linux_x86 opengrep
mkdir psalm-6.19.1
cp "$control/psalm/composer.json" "$control/psalm/composer.lock" psalm-6.19.1/
(
    cd psalm-6.19.1
    php ../composer.phar install --no-dev --no-scripts --no-plugins --no-interaction --no-progress --prefer-dist
    check 5a44e752f8b44a3f86e2fefe452bf31daa496ce29900e99b856e9c0b768f4434 composer.lock
    check d99a0fef79c20f70bd5f724f7118623e009865356a99e0fa8988b9ad1f2fdd91 vendor/vimeo/psalm/psalm
    chmod 0700 vendor/vimeo/psalm/psalm
)
php -v > "$base/receipts/php-version.txt"
php composer.phar --version > "$base/receipts/composer-version.txt"
./gitleaks version > "$base/receipts/gitleaks-version.txt"
./opengrep --version > "$base/receipts/opengrep-version.txt"
php psalm-6.19.1/vendor/vimeo/psalm/psalm --version > "$base/receipts/psalm-version.txt"
