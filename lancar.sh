#!/usr/bin/env bash
# Lança o devkit 2.1.0: confere o recibo do G6, envia a tag assinada, espera o workflow publicar, anexa o recibo e
# apaga as branches temporárias. Nada é enviado antes de o recibo ser aprovado.
# Se parar, rode de novo: ele continua de onde parou.
set -uo pipefail
cd -- "$(dirname -- "${BASH_SOURCE[0]}")" || exit 1
kit=$PWD

readonly REPOSITORY=KaririCode-PHP/devkit TAG=v2.1.0 BRANCH=release-kit-v2.1.0
readonly GATE_REPOSITORY=KaririCode-PHP/logging CONTROL=owner/g6-devkit-2.1.0
readonly REVISION=327813c17b124a5d4ab58e9ab9393e0150529586
readonly TAG_OBJECT=8a7b4051f8714d68c4055030e5d71d159cb85537
readonly SIGNER=walmir-silva
readonly SIGNING_KEY='ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIDmSsDzOVVhpFWc5nrbDYHcHVmuC4xZow4fmd5NU7f+H'

# O recibo: execução 53149450488 do logging. Os dois SHA-256 vêm do log dela, não do recibo (§24.4).
readonly GATE_RUN=53149450488
readonly RECEIPT=repos/KaririCode-PHP/logging/actions/artifacts/18405606737/zip
readonly RECEIPT_SHA256=5e2069a652d00a29fd4cbb8a05c232bff6e7fc68de07916f0420e94b53af5e12
readonly EVIDENCE_SHA256=5603fd231cfcaa361d463ab83007835df32d14de43e0bea85454fdd579bed2a9
readonly CONFIG_SHA256=b703af954518c72d69eab9cf33c8060a2964c374592fc427b7d09c12248dc71d
readonly POLICY_SHA256=7ea49710bc6e7d638b83fec1c08efb065a69e2e5865c3d37f87d8bfd4528dbf2
readonly SPECIFICATION_TAG=v4.12.0
readonly SPECIFICATION_COMMIT=3e349ea8d94aa20e590ba69f4f289b2b1aea085d

parar() { printf 'PAROU: %s\n' "$1" >&2; exit 1; }
passo() { printf '\n== %s\n' "$1"; }

falta=(); for t in gh jq python3; do command -v "$t" >/dev/null || falta+=("$t"); done
[[ ${#falta[@]} == 0 ]] || { sudo apt-get update -qq && sudo apt-get install -y -qq "${falta[@]}"; }
work=$(mktemp -d); trap 'rm -rf -- "$work"' EXIT
github=(git -c credential.helper= -c 'credential.helper=!gh auth git-credential')

# O token tem de baixar o recibo e poder enviar ao devkit. Nada é enviado aqui.
acesso() {
    gh api "$RECEIPT" > "$work/candidate-g6-evidence.zip" 2>/dev/null \
        && "${github[@]}" push --dry-run "https://github.com/$REPOSITORY" HEAD:refs/heads/zz-teste-de-acesso >/dev/null 2>&1
}
if ! acesso; then
    printf '\nDigite o código que vai aparecer em https://github.com/login/device e autorize.\n\n'
    unset GITHUB_TOKEN GH_TOKEN
    gh auth login --hostname github.com --git-protocol https --web || exit 1
    acesso || parar 'não consegui baixar o recibo do G6 ou não posso enviar ao devkit; nada foi enviado'
fi

passo 'Recibo do portão de segurança (G6)'
[[ "$(sha256sum "$work/candidate-g6-evidence.zip" | cut -d' ' -f1)" == "$RECEIPT_SHA256" ]] || parar 'o recibo baixado não é o que a execução enviou'
mkdir "$work/receipt" && python3 -I -m zipfile -e "$work/candidate-g6-evidence.zip" "$work/receipt" || parar 'não consegui abrir o recibo'
git clone --quiet "https://github.com/$REPOSITORY" "$work/devkit" \
    && git -C "$work/devkit" -c advice.detachedHead=false checkout --quiet --detach "$REVISION" || parar 'não consegui clonar o devkit'
git clone --quiet --depth 1 --branch "$SPECIFICATION_TAG" https://github.com/KaririCode-PHP/specification "$work/specification" 2>/dev/null \
    || parar 'não consegui clonar a Specification'
[[ "$(git -C "$work/specification" rev-parse HEAD)" == "$SPECIFICATION_COMMIT" ]] || parar "a tag $SPECIFICATION_TAG da Specification está em outro commit"
sums=$(sha256sum "$work/receipt/SHA256SUMS" | cut -d' ' -f1)
python3 -I "$work/specification/tools/verify_security_receipt.py" --receipt "$work/receipt" --sums-sha256 "$sums" \
    --repository "$REPOSITORY" --checkout "$work/devkit" \
    --config-sha256 "$CONFIG_SHA256" --policy-sha256 "$POLICY_SHA256" > "$work/decision.json"
jq -e --arg evidence "$EVIDENCE_SHA256" --arg revision "$REVISION" \
    '.result == "passed" and .evidence_sha256 == $evidence and .revision == $revision' "$work/decision.json" >/dev/null \
    || { cat "$work/decision.json" >&2; parar 'o recibo não passa'; }
jq -r '"aprovado, com \(.fail_closed_tests.run) testes fail-closed"' "$work/decision.json"

passo "Tag assinada $TAG"
gh api "users/$SIGNER/ssh_signing_keys" --paginate --jq '.[].key' | grep -qF -- "$SIGNING_KEY" \
    || parar "cadastre a chave como Signing Key em https://github.com/settings/ssh/new e rode de novo: $SIGNING_KEY"
cd "$work/devkit" || exit 1
no_github=$(git ls-remote --tags origin "refs/tags/$TAG" | cut -f1)
if [[ -z "$no_github" ]]; then
    [[ "$(git ls-remote origin refs/heads/main | cut -f1)" == "$REVISION" ]] || parar 'a main do devkit mudou depois da assinatura; me avise'
    [[ "$(git hash-object -t tag -w --stdin < "$kit/$TAG.tag")" == "$TAG_OBJECT" ]] || parar 'a tag assinada foi alterada'
    git update-ref "refs/tags/$TAG" "$TAG_OBJECT" && "${github[@]}" push --quiet origin "refs/tags/$TAG" || parar 'o GitHub recusou a tag'
    echo 'enviada'
elif [[ "$no_github" == "$TAG_OBJECT" ]]; then
    echo 'já estava no GitHub'
else
    parar "já existe outra tag $TAG no GitHub"
fi

passo 'Publicação pelo workflow do devkit, cerca de cinco minutos'
publicada() { gh release view "$TAG" --repo "$REPOSITORY" >/dev/null 2>&1; }
for _ in {1..80}; do
    publicada && break
    estado=$(gh run list --repo "$REPOSITORY" --workflow release.yml --branch "$TAG" --limit 1 --json conclusion --jq '.[0].conclusion' 2>/dev/null)
    [[ "$estado" == failure || "$estado" == cancelled ]] && break
    sleep 15
done
publicada || parar "a release não apareceu; veja https://github.com/$REPOSITORY/actions/workflows/release.yml"
echo 'publicada'

passo 'Recibo na release'
gh release view "$TAG" --repo "$REPOSITORY" --json body --jq .body > "$work/notes.md" || parar 'não li as notas da release'
if ! grep -q '^## Security gate (G6)' "$work/notes.md"; then
    cat >> "$work/notes.md" <<NOTES

## Security gate (G6)

The gate passed on the released commit \`$REVISION\`. A workflow of another repository ran it: [run $GATE_RUN](https://github.com/$GATE_REPOSITORY/actions/runs/$GATE_RUN).
The executor was KaririCode DevKit 1.15.0, \`kcode.phar\`, SHA-256 \`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a\`. The verifier of [Specification 4.12.0](https://github.com/KaririCode-PHP/specification/releases/tag/v4.12.0) decided the receipt.
\`candidate-g6-evidence.zip\` is the receipt, and the SHA-256 of its \`SHA256SUMS\` is \`$sums\`.
NOTES
fi
gh release upload "$TAG" "$work/candidate-g6-evidence.zip" --repo "$REPOSITORY" --clobber \
    && gh release edit "$TAG" --repo "$REPOSITORY" --notes-file "$work/notes.md" >/dev/null \
    || parar 'a release saiu, mas o recibo não foi anexado; rode de novo'
echo 'anexado'

passo 'Limpeza'
for alvo in "$REPOSITORY $BRANCH" "$GATE_REPOSITORY $CONTROL"; do
    read -r repo branch <<< "$alvo"
    if gh api -X DELETE "repos/$repo/git/refs/heads/$branch" >/dev/null 2>&1; then
        echo "branch temporária $branch apagada em $repo"
    else
        echo "apague a branch $branch em https://github.com/$repo/branches"
    fi
done
printf '\nPRONTO: https://github.com/%s/releases/tag/%s\nPode apagar este Codespace em https://github.com/codespaces\n' "$REPOSITORY" "$TAG"
