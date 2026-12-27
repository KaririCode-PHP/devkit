#!/usr/bin/env bash
# The owner chooses only these 12 projects; no arbitrary repository or ref.
set -euo pipefail
[[ $# == 1 && -f "$1" && ! -L "$1" ]]
(( $(wc -c <"$1") <= 65536 ))
jq -e --argjson approved '{"KaririCode-PHP/cache":17,"KaririCode-PHP/class-discovery":28,"KaririCode-PHP/configurator":24,"KaririCode-PHP/contract":60,"KaririCode-PHP/data-structure":28,"KaririCode-PHP/exception":36,"KaririCode-PHP/nosql":13,"KaririCode-PHP/processor-pipeline":29,"KaririCode-PHP/redis":9,"KaririCode-PHP/service-client":16,"KaririCode-PHP/serializer":19,"KaririCode-PHP/validator":19}' '
  type == "object" and (keys == ["include","schema_version"])
  and .schema_version == "1.0"
  and (.include | type == "array" and length == 12)
  and (.include | map(.repository) | unique | length == 12)
  and all(.include[];
    (keys == ["config_sha256","pr","repository","revision","slug","source_sha256","tree"])
    and (.repository | type == "string")
    and (.slug | type == "string")
    and ("KaririCode-PHP/" + .slug == .repository)
    and (.pr | type == "number")
    and ($approved[.repository] == .pr)
    and (.config_sha256 == (if .repository == "KaririCode-PHP/serializer" then "6e011efb01895c46333cad840124ddb5e1cf04379b54b3f3c28ce5f37d9dea03" else "b703af954518c72d69eab9cf33c8060a2964c374592fc427b7d09c12248dc71d" end))
    and (.revision | type == "string" and test("^[0-9a-f]{40}$"))
    and (.tree | type == "string" and test("^[0-9a-f]{40}$"))
    and (.source_sha256 | type == "string" and test("^[0-9a-f]{64}$"))
  )
' "$1" >/dev/null
