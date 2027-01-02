#!/usr/bin/env bash
# The exact Serializer-specific policy is not transferred to any other project.
set -euo pipefail
[[ $# == 2 ]]
case "$1" in
    KaririCode-PHP/serializer)
        [[ "$2" == 6e011efb01895c46333cad840124ddb5e1cf04379b54b3f3c28ce5f37d9dea03 ]]
        printf '%s\n' serializer-security-config.json
        ;;
    KaririCode-PHP/ai-agent|KaririCode-PHP/ai-knowledge|KaririCode-PHP/ai-platform|KaririCode-PHP/async|KaririCode-PHP/async-primitives|KaririCode-PHP/authenticator|KaririCode-PHP/authorization|KaririCode-PHP/cache|KaririCode-PHP/calendar|KaririCode-PHP/circuit-breaker|KaririCode-PHP/class-discovery|KaririCode-PHP/cli|KaririCode-PHP/configurator|KaririCode-PHP/console|KaririCode-PHP/contract|KaririCode-PHP/data-structure|KaririCode-PHP/database|KaririCode-PHP/dataflow|KaririCode-PHP/dependency-injection|KaririCode-PHP/dotenv|KaririCode-PHP/email|KaririCode-PHP/error-handling|KaririCode-PHP/event-dispatcher|KaririCode-PHP/eventloop|KaririCode-PHP/exception|KaririCode-PHP/framework|KaririCode-PHP/graphql|KaririCode-PHP/grpc|KaririCode-PHP/hateoas|KaririCode-PHP/http|KaririCode-PHP/i18n|KaririCode-PHP/idempotency|KaririCode-PHP/logging|KaririCode-PHP/mapper|KaririCode-PHP/mcp|KaririCode-PHP/normalizer|KaririCode-PHP/nosql|KaririCode-PHP/notification|KaririCode-PHP/observability|KaririCode-PHP/openapi|KaririCode-PHP/orm|KaririCode-PHP/parser|KaririCode-PHP/processor-pipeline|KaririCode-PHP/property-inspector|KaririCode-PHP/query-filter|KaririCode-PHP/queue|KaririCode-PHP/rate-limiter|KaririCode-PHP/redis|KaririCode-PHP/rest-api|KaririCode-PHP/router|KaririCode-PHP/runtime|KaririCode-PHP/saml|KaririCode-PHP/sanitizer|KaririCode-PHP/service-client|KaririCode-PHP/sse|KaririCode-PHP/template|KaririCode-PHP/tenancy|KaririCode-PHP/transformer|KaririCode-PHP/validator|KaririCode-PHP/webhook|KaririCode-PHP/websocket)
        [[ "$2" == b703af954518c72d69eab9cf33c8060a2964c374592fc427b7d09c12248dc71d ]]
        printf '%s\n' security-config.json
        ;;
    *) exit 2 ;;
esac
