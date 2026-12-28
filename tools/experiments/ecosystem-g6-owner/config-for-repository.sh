#!/usr/bin/env bash
# The exact Serializer-specific policy is not transferred to any other project.
set -euo pipefail
[[ $# == 2 ]]
case "$1" in
    KaririCode-PHP/serializer)
        [[ "$2" == 6e011efb01895c46333cad840124ddb5e1cf04379b54b3f3c28ce5f37d9dea03 ]]
        printf '%s\n' serializer-security-config.json
        ;;
    KaririCode-PHP/cache|KaririCode-PHP/class-discovery|KaririCode-PHP/configurator|KaririCode-PHP/contract|KaririCode-PHP/data-structure|KaririCode-PHP/exception|KaririCode-PHP/nosql|KaririCode-PHP/parser|KaririCode-PHP/processor-pipeline|KaririCode-PHP/redis|KaririCode-PHP/service-client|KaririCode-PHP/validator)
        [[ "$2" == b703af954518c72d69eab9cf33c8060a2964c374592fc427b7d09c12248dc71d ]]
        printf '%s\n' security-config.json
        ;;
    *) exit 2 ;;
esac
